<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\PlatformRole;
use App\Models\User;
use App\Services\MidtransSnapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use RuntimeException;
use Tests\TestCase;

/**
 * `POST /api/invoices/{ulid}/payment`: ganti metode bayar. Yang dijaga
 * pertama-tama adalah uang: tidak pernah ada dua order yang sama-sama bisa
 * dibayar untuk satu pembelian, dan status invoice lama tidak ditulis di sini.
 */
class InvoicePaymentMethodTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;

    private Entity $entity;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Plan::factory()->default()->create(['slug' => 'free', 'name' => 'Free']);
        $this->plan = Plan::factory()->create(['name' => 'Premium', 'price_monthly' => 50000, 'price_yearly' => 500000]);
        $this->entity = Entity::factory()->create();
        $this->owner = $this->member($this->entity, 'owner', withPermission: true);
    }

    private function member(Entity $entity, string $role, bool $withPermission): User
    {
        $entityRole = EntityRole::firstOrCreate(['slug' => $role], ['name' => $role]);
        $permission = Permission::firstOrCreate(
            ['slug' => 'entity.subscription.manage'],
            ['scope' => 'entity', 'description' => 'Kelola langganan']
        );

        if ($withPermission) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $entityRole->id, 'role_scope' => 'entity', 'permission_id' => $permission->id, 'created_at' => now(),
            ]);
        }

        $user = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id, 'user_id' => $user->id, 'entity_role_id' => $entityRole->id, 'accepted_at' => now(),
        ]);

        return $user;
    }

    /** @param array<string, mixed> $attributes */
    private function invoice(array $attributes = []): Invoice
    {
        $invoice = Invoice::factory()->create($attributes + [
            'entity_id' => $this->entity->id,
            'plan_id' => $this->plan->id,
            'plan_name_snapshot' => $this->plan->name,
            'amount' => 50000,
        ]);
        Payment::factory()->forInvoice($invoice)->create();

        return $invoice;
    }

    /** `$cancels` = berapa kali pembatalan HARUS terjadi, `$tokens` idem. */
    private function midtrans(?string $status, int $cancels, int $tokens, bool $cancelFails = false): void
    {
        $this->mock(MidtransSnapService::class, function (MockInterface $mock) use ($status, $cancels, $tokens, $cancelFails): void {
            $mock->shouldReceive('status')->andReturn($status);
            $cancel = $mock->shouldReceive('cancel')->times($cancels);
            if ($cancelFails) {
                $cancel->andThrow(new RuntimeException('412'));
            }
            $mock->shouldReceive('token')->times($tokens)
                ->andReturn(['snap_token' => 'snap-token-palsu', 'redirect_url' => 'https://app.sandbox.midtrans.com/palsu']);
        });
    }

    private function reopen(Invoice $invoice, ?User $user = null): TestResponse
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user ?? $this->owner))
            ->postJson("/api/invoices/{$invoice->ulid}/payment");
    }

    public function test_chosen_method_is_cancelled_and_replaced_by_a_new_invoice(): void
    {
        $this->midtrans('pending', cancels: 1, tokens: 1);
        $old = $this->invoice();

        $this->reopen($old)->assertOk()
            ->assertJsonPath('data.snap_token', 'snap-token-palsu')
            ->assertJsonPath('data.settled', false)
            ->assertJsonPath('data.invoice.amount', 50000);

        $new = Invoice::where('entity_id', $this->entity->id)->whereKeyNot($old->id)->sole();
        $this->assertNotSame($old->number, $new->number);
        $this->assertSame($old->plan_id, $new->plan_id);
        $this->assertSame('pending', $new->status);
        $this->assertDatabaseHas('payments', ['gateway_order_id' => $new->number, 'status' => 'pending']);

        // Status lama menunggu webhook `cancel`, tidak ditulis di sini.
        $this->assertSame('pending', $old->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'invoice.payment_method_changed', 'actor_id' => $this->owner->id, 'subject_id' => $old->id,
        ]);
    }

    public function test_unchosen_method_reuses_the_same_invoice(): void
    {
        $this->midtrans(null, cancels: 0, tokens: 1);
        $invoice = $this->invoice();

        $this->reopen($invoice)->assertOk()->assertJsonPath('data.invoice.id', $invoice->ulid);

        $this->assertSame(1, Invoice::count());
        $this->assertSame(1, Payment::count());
    }

    public function test_unchosen_method_past_due_gets_a_new_invoice(): void
    {
        $this->midtrans(null, cancels: 0, tokens: 1);
        $invoice = $this->invoice(['issued_at' => now()->subDays(2), 'due_at' => now()->subDay()]);

        $this->reopen($invoice)->assertOk();

        $this->assertSame(2, Invoice::count());
    }

    public function test_paid_at_midtrans_but_not_yet_confirmed_is_refused(): void
    {
        foreach (['settlement', 'capture'] as $status) {
            $this->midtrans($status, cancels: 0, tokens: 0);
            $this->reopen($this->invoice())->assertConflict();
        }

        $this->assertSame(2, Invoice::count());
    }

    public function test_failed_cancellation_never_issues_a_second_payable_order(): void
    {
        $this->midtrans('pending', cancels: 1, tokens: 0, cancelFails: true);

        $this->reopen($this->invoice())->assertServiceUnavailable();

        $this->assertSame(1, Invoice::count());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'invoice.payment_method_changed']);
    }

    public function test_nothing_is_cancelled_when_the_plan_can_no_longer_be_bought(): void
    {
        $this->midtrans('pending', cancels: 0, tokens: 0);
        $invoice = $this->invoice();
        $this->plan->update(['is_active' => false]);

        $this->reopen($invoice)->assertUnprocessable();
    }

    public function test_only_pending_invoices_can_be_reopened(): void
    {
        $this->midtrans('pending', cancels: 0, tokens: 0);

        foreach (['paid', 'failed', 'expired', 'refunded'] as $status) {
            $this->reopen($this->invoice(['status' => $status]))->assertConflict();
        }
    }

    public function test_double_click_is_refused_while_the_first_request_runs(): void
    {
        $this->midtrans('pending', cancels: 0, tokens: 0);
        $invoice = $this->invoice();
        $lock = Cache::lock('invoice-payment:'.$invoice->id, 60);
        $this->assertTrue($lock->get());

        try {
            $this->reopen($invoice)->assertConflict();
        } finally {
            $lock->release();
        }
    }

    public function test_only_members_with_subscription_permission_can_change_it(): void
    {
        $this->midtrans('pending', cancels: 0, tokens: 0);
        $invoice = $this->invoice();

        $operator = $this->member($this->entity, 'operator', withPermission: false);
        $stranger = $this->member(Entity::factory()->create(), 'owner', withPermission: true);

        // Staf platform boleh MEMBACA tagihan ini, tetapi tidak menggantinya.
        $role = PlatformRole::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
        $view = Permission::firstOrCreate(['slug' => 'payments.view'], ['scope' => 'platform', 'description' => 'Lihat pembayaran']);
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id, 'role_scope' => 'platform', 'permission_id' => $view->id, 'created_at' => now(),
        ]);
        $staff = User::factory()->create(['platform_role_id' => $role->id]);

        foreach ([$operator, $stranger, $staff] as $user) {
            $this->reopen($invoice, $user)->assertForbidden();
        }
        $this->getJson("/api/invoices/{$invoice->ulid}")->assertOk();
    }

    public function test_anonymous_cannot_change_it(): void
    {
        $this->midtrans('pending', cancels: 0, tokens: 0);

        $this->postJson("/api/invoices/{$this->invoice()->ulid}/payment")->assertUnauthorized();
    }

    public function test_detail_names_the_chosen_method_and_the_list_does_not_carry_it(): void
    {
        $chosen = $this->invoice();
        $chosen->payments()->update(['payment_type' => 'qris']);
        $unchosen = $this->invoice();
        $auth = $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($this->owner));

        $auth->getJson("/api/invoices/{$chosen->ulid}")->assertJsonPath('data.payment_method', 'QRIS');
        $auth->getJson("/api/invoices/{$unchosen->ulid}")->assertJsonPath('data.payment_method', null);
        $list = $auth->getJson("/api/entities/{$this->entity->ulid}/invoices")->assertOk()->json('data');
        $this->assertCount(2, $list);
        $this->assertArrayNotHasKey('payment_method', $list[1]);
    }

    public function test_reissued_token_expires_with_the_invoice_not_a_full_window_later(): void
    {
        $service = app(MidtransSnapService::class);

        $fresh = $service->params($this->invoice())['custom_expiry'];
        $resumed = $service->params($this->invoice([
            'issued_at' => now()->subHours(20), 'due_at' => now()->addHours(4),
        ]))['custom_expiry'];

        $this->assertSame((int) config('midtrans.payment_expiry_duration'), $fresh['expiry_duration']);
        $this->assertSame('minute', $resumed['unit']);
        $this->assertEqualsWithDelta(240, $resumed['expiry_duration'], 1);
    }
}
