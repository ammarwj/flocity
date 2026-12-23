<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DiscountCode;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\EntityVerification;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\PlatformRole;
use App\Models\Subscription;
use App\Models\User;
use App\Services\MidtransSnapService;
use App\Services\SubscriptionActivationService;
use App\Services\ZeroAmountSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use LogicException;
use Mockery\MockInterface;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Kode diskon checkout paket (keputusan user 2026-12-23): persen atau
 * nominal dari HARGA NORMAL lalu kredit, kuota + sekali per entitas,
 * semua paket kecuali dibatasi, dan Rp0 mengaktifkan tanpa Midtrans.
 *
 * Setiap test MEMBANDINGKAN: dengan kode vs tanpa, paket yang dicakup vs
 * tidak, entitas pertama vs kedua, 100% vs 50%. "Kode memotong harga"
 * saja akan hijau walau potongan dihitung sesudah kredit, kuota tidak
 * pernah dibaca, atau Rp0 diam-diam memanggil Snap.
 */
class DiscountCodeTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_KEY = 'SB-Mid-server-KUNCI-UJI-BUKAN-RAHASIA';

    private Plan $basic;

    private Plan $premium;

    private int $snapCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('midtrans.server_key', self::SERVER_KEY);
        Carbon::setTestNow('2026-12-23 10:00:00');

        $this->mock(MidtransSnapService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('token')->andReturnUsing(function () {
                $this->snapCalls++;

                return ['snap_token' => 'snap-token-palsu', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/palsu'];
            });
        });

        Plan::factory()->default()->create(['slug' => 'free', 'name' => 'Free']);
        $this->basic = Plan::factory()->create([
            'slug' => 'basic', 'name' => 'Basic', 'price_monthly' => 20000, 'price_yearly' => 200000, 'sort_order' => 2,
        ]);
        $this->premium = Plan::factory()->create([
            'slug' => 'premium', 'name' => 'Premium', 'price_monthly' => 50000, 'price_yearly' => 500000, 'sort_order' => 3,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---- pembantu ----

    private function owner(?Entity $entity = null): array
    {
        $entity ??= Entity::factory()->create();
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
        $permission = Permission::firstOrCreate(
            ['slug' => 'entity.subscription.manage'],
            ['scope' => 'entity', 'description' => 'Kelola langganan']
        );
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id, 'role_scope' => 'entity', 'permission_id' => $permission->id, 'created_at' => now(),
        ]);

        $user = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id, 'user_id' => $user->id, 'entity_role_id' => $role->id, 'accepted_at' => now(),
        ]);

        return [$entity, $user];
    }

    private function platformUser(string $slug, bool $withDiscountPermission): User
    {
        $role = PlatformRole::firstOrCreate(['slug' => $slug], ['name' => $slug]);

        if ($withDiscountPermission) {
            $permission = Permission::firstOrCreate(
                ['slug' => 'discount_codes.manage'],
                ['scope' => 'platform', 'description' => 'Kode diskon']
            );
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $role->id, 'role_scope' => 'platform', 'permission_id' => $permission->id, 'created_at' => now(),
            ]);
        }

        return User::factory()->create(['platform_role_id' => $role->id]);
    }

    private function as(User $user): static
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user));
    }

    /** @param array<string, mixed> $attributes */
    private function code(string $code, string $type, int $value, array $attributes = []): DiscountCode
    {
        return DiscountCode::create(['code' => $code, 'type' => $type, 'value' => $value] + $attributes);
    }

    private function checkout(User $user, Entity $entity, Plan $plan, string $period, ?string $code = null): TestResponse
    {
        return $this->as($user)->postJson("/api/entities/{$entity->ulid}/checkout", array_filter([
            'plan' => $plan->ulid,
            'billing_period' => $period,
            'discount_code' => $code,
        ]));
    }

    /** @return array<string, mixed> */
    private function quote(User $user, Entity $entity, Plan $plan, string $period, ?string $code = null): array
    {
        $url = "/api/entities/{$entity->ulid}/checkout-quotes".($code !== null ? '?code='.urlencode($code) : '');
        $rows = $this->as($user)->getJson($url)->assertOk()->json('data');

        return collect($rows)->first(fn ($row) => $row['plan']['slug'] === $plan->slug && $row['billing_period'] === $period);
    }

    private function payByWebhook(Invoice $invoice): TestResponse
    {
        $gross = number_format($invoice->amount, 2, '.', '');

        return $this->postJson('/api/webhooks/midtrans', [
            'order_id' => $invoice->number,
            'status_code' => '200',
            'gross_amount' => $gross,
            'transaction_status' => 'settlement',
            'transaction_id' => 'trx-'.$invoice->number,
            'payment_type' => 'qris',
            'fraud_status' => 'accept',
            'signature_key' => hash('sha512', $invoice->number.'200'.$gross.self::SERVER_KEY),
        ]);
    }

    // ---- admin ----

    public function test_only_staff_with_discount_permission_can_create_and_a_refused_create_writes_nothing(): void
    {
        $super = $this->platformUser('super_admin', withDiscountPermission: true);
        $admin = $this->platformUser('admin', withDiscountPermission: false);
        [, $owner] = $this->owner();

        $body = ['code' => 'hemat10', 'type' => 'percent', 'value' => 10];

        $this->as($admin)->postJson('/api/admin/discount-codes', $body)
            ->assertForbidden()->assertJsonPath('message', 'Tidak berhak mengelola kode diskon.');
        $this->as($owner)->postJson('/api/admin/discount-codes', $body)
            ->assertForbidden()->assertJsonPath('message', 'Hanya staf platform yang dapat mengakses area ini.');
        $this->assertSame(0, DiscountCode::count());

        $this->as($super)->postJson('/api/admin/discount-codes', $body + ['plans' => [$this->premium->ulid]])
            ->assertCreated()
            ->assertJsonPath('data.code', 'HEMAT10')
            ->assertJsonPath('data.plans.0.name', 'Premium');

        $code = DiscountCode::sole();
        $this->assertSame($super->id, AuditLog::where('action', 'discount_code.created')->where('subject_id', $code->id)->value('actor_id'));

        // Kode sama beda huruf ditolak; persen di atas 100 ditolak.
        $this->as($super)->postJson('/api/admin/discount-codes', ['code' => 'HEMAT10', 'type' => 'amount', 'value' => 5000])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->as($super)->postJson('/api/admin/discount-codes', ['code' => 'LEBIH', 'type' => 'percent', 'value' => 101])
            ->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->assertSame(1, DiscountCode::count());
    }

    public function test_switching_an_amount_code_to_percent_is_checked_against_the_stored_value(): void
    {
        $super = $this->platformUser('super_admin', withDiscountPermission: true);
        $big = $this->code('POTONG50K', 'amount', 50000);
        $small = $this->code('POTONG50', 'amount', 50);

        $this->as($super)->putJson("/api/admin/discount-codes/{$big->ulid}", ['type' => 'percent'])
            ->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->as($super)->putJson("/api/admin/discount-codes/{$small->ulid}", ['type' => 'percent'])
            ->assertOk()->assertJsonPath('data.type', 'percent');

        $this->assertSame('amount', $big->fresh()->type);
    }

    public function test_admin_list_counts_redemptions_per_code(): void
    {
        $super = $this->platformUser('super_admin', withDiscountPermission: true);
        $used = $this->code('DIPAKAI', 'percent', 10);
        $this->code('BELUM', 'percent', 10);

        [$entity, $owner] = $this->owner();
        $this->checkout($owner, $entity, $this->basic, 'yearly', 'dipakai')->assertCreated();
        $this->payByWebhook(Invoice::where('entity_id', $entity->id)->sole())->assertOk();

        $rows = collect($this->as($super)->getJson('/api/admin/discount-codes')->assertOk()->json('data'))->keyBy('code');

        $this->assertSame(1, $rows['DIPAKAI']['redeemed_count']);
        $this->assertSame(0, $rows['BELUM']['redeemed_count']);

        $detail = $this->as($super)->getJson("/api/admin/discount-codes/{$used->ulid}")->assertOk();
        $detail->assertJsonCount(1, 'redemptions')->assertJsonPath('redemptions.0.entity.name', $entity->name);
    }

    // ---- hitungan ----

    public function test_percent_comes_off_the_list_price_before_upgrade_credit(): void
    {
        $this->code('HEMAT10', 'percent', 10);
        [$entity, $owner] = $this->owner();

        // Basic tahunan dibayar 200.000, sisa 300 dari 365 hari: kredit 164.383.
        $startedAt = now()->subDays(65);
        $paid = Invoice::factory()->create([
            'entity_id' => $entity->id, 'plan_id' => $this->basic->id, 'plan_name_snapshot' => 'Basic',
            'billing_period_snapshot' => 'yearly', 'amount' => 200000, 'status' => 'paid', 'paid_at' => $startedAt,
        ]);
        Subscription::create([
            'entity_id' => $entity->id, 'plan_id' => $this->basic->id, 'status' => 'active', 'billing_period' => 'yearly',
            'started_at' => $startedAt, 'ends_at' => $startedAt->copy()->addDays(365), 'source_invoice_id' => $paid->id,
        ]);

        $without = $this->quote($owner, $entity, $this->premium, 'yearly');
        $with = $this->quote($owner, $entity, $this->premium, 'yearly', 'hemat10');

        $this->assertSame(0, $without['discount_amount']);
        $this->assertSame(500000 - 164383, $without['amount_due']);

        // 10% x 500.000 (harga normal), BUKAN 10% x sisa sesudah kredit.
        $this->assertSame(50000, $with['discount_amount']);
        $this->assertSame(164383, $with['credit_amount']);
        $this->assertSame(500000 - 50000 - 164383, $with['amount_due']);

        $this->checkout($owner, $entity, $this->premium, 'yearly', 'hemat10')->assertCreated();
        $invoice = Invoice::where('entity_id', $entity->id)->where('status', 'pending')->sole();
        $this->assertSame($with['amount_due'], $invoice->amount);
        $this->assertSame('HEMAT10', $invoice->discount_code_snapshot);
        $this->assertSame(50000, $invoice->discount_amount);
        $this->assertSame($invoice->amount, Payment::where('invoice_id', $invoice->id)->value('amount'));
    }

    public function test_plan_and_period_restrictions_apply_per_row(): void
    {
        $code = $this->code('PREMTAHUN', 'amount', 100000, ['billing_period' => 'yearly']);
        $code->plans()->sync([$this->premium->id]);
        [$entity, $owner] = $this->owner();

        $premiumYearly = $this->quote($owner, $entity, $this->premium, 'yearly', 'premtahun');
        $premiumMonthly = $this->quote($owner, $entity, $this->premium, 'monthly', 'premtahun');
        $basicYearly = $this->quote($owner, $entity, $this->basic, 'yearly', 'premtahun');

        $this->assertSame(100000, $premiumYearly['discount_amount']);
        $this->assertNull($premiumYearly['discount_error']);
        $this->assertSame(0, $premiumMonthly['discount_amount']);
        $this->assertSame('Kode diskon ini hanya berlaku untuk periode tahunan.', $premiumMonthly['discount_error']);
        $this->assertSame('Kode diskon ini tidak berlaku untuk paket Basic.', $basicYearly['discount_error']);

        $this->checkout($owner, $entity, $this->basic, 'yearly', 'premtahun')
            ->assertUnprocessable()->assertJsonValidationErrors('discount_code');
        $this->assertSame(0, Invoice::count());
        $this->checkout($owner, $entity, $this->premium, 'yearly', 'premtahun')->assertCreated();
    }

    public function test_code_that_was_changed_after_checkout_leaves_the_issued_invoice_alone(): void
    {
        $code = $this->code('HEMAT10', 'percent', 10);
        [$entity, $owner] = $this->owner();

        $this->checkout($owner, $entity, $this->basic, 'yearly', 'HEMAT10')->assertCreated();
        $code->update(['value' => 50]);

        $invoice = Invoice::sole();
        $this->assertSame(20000, $invoice->discount_amount);
        $this->assertSame(180000, $invoice->amount);
        $this->assertSame(100000, $this->quote($owner, $entity, $this->basic, 'yearly', 'HEMAT10')['discount_amount']);
    }

    // ---- siapa yang boleh memakai ----

    public function test_unknown_inactive_expired_and_future_codes_get_the_same_answer_and_a_valid_one_works(): void
    {
        [$entity, $owner] = $this->owner();
        $this->code('MATI', 'percent', 10, ['is_active' => false]);
        $this->code('LEWAT', 'percent', 10, ['ends_at' => now()->subMinute()]);
        $this->code('NANTI', 'percent', 10, ['starts_at' => now()->addDay()]);
        $this->code('AKTIF', 'percent', 10, ['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);

        $messages = [];
        foreach (['TIDAKADA', 'MATI', 'LEWAT', 'NANTI'] as $raw) {
            $messages[$raw] = $this->as($owner)->getJson("/api/entities/{$entity->ulid}/checkout-quotes?code={$raw}")
                ->assertUnprocessable()
                ->json('errors.discount_code.0');
        }

        $this->assertCount(1, array_unique($messages), 'Pesan berbeda membocorkan kode mana yang pernah ada.');
        $this->assertSame(20000, $this->quote($owner, $entity, $this->basic, 'yearly', ' aktif ')['discount_amount']);
    }

    public function test_quota_counts_entities_and_a_pending_hold_expires_with_its_due_date(): void
    {
        $this->code('SATU', 'percent', 10, ['max_redemptions' => 1]);
        [$first, $firstOwner] = $this->owner();
        [$second, $secondOwner] = $this->owner();

        // Entitas pertama menahan kuota (invoice menunggu, belum jatuh tempo).
        $this->checkout($firstOwner, $first, $this->basic, 'yearly', 'SATU')->assertCreated();
        // Mencoba ulang tidak menghabiskan kuota kedua.
        $this->checkout($firstOwner, $first, $this->basic, 'yearly', 'SATU')->assertCreated();

        $this->checkout($secondOwner, $second, $this->basic, 'yearly', 'SATU')
            ->assertUnprocessable()
            ->assertJsonPath('errors.discount_code.0', 'Kuota kode diskon ini sudah habis.');

        // Sesudah jatuh tempo tanpa bayar, kuotanya kembali.
        Carbon::setTestNow(now()->addDays(2));
        $this->checkout($secondOwner, $second, $this->basic, 'yearly', 'SATU')->assertCreated();
    }

    public function test_an_entity_uses_a_code_once_while_another_entity_of_the_same_owner_still_can(): void
    {
        $this->code('SEKALI', 'percent', 10);
        [$entity, $owner] = $this->owner();
        [$sibling] = $this->owner();
        EntityMember::create([
            'entity_id' => $sibling->id, 'user_id' => $owner->id,
            'entity_role_id' => EntityRole::where('slug', 'owner')->value('id'), 'accepted_at' => now(),
        ]);

        $this->checkout($owner, $entity, $this->basic, 'yearly', 'SEKALI')->assertCreated();
        $this->payByWebhook(Invoice::where('entity_id', $entity->id)->sole())->assertOk();

        $this->checkout($owner, $entity, $this->premium, 'yearly', 'SEKALI')
            ->assertUnprocessable()
            ->assertJsonPath('errors.discount_code.0', 'Kode diskon ini sudah pernah dipakai untuk entitas ini.');
        $this->checkout($owner, $sibling, $this->basic, 'yearly', 'SEKALI')->assertCreated();
    }

    // ---- Rp0 ----

    public function test_full_discount_activates_without_midtrans_while_half_discount_goes_to_snap(): void
    {
        $this->code('GRATIS', 'percent', 100);
        $this->code('SETENGAH', 'percent', 50);
        [$free, $freeOwner] = $this->owner();
        [$half, $halfOwner] = $this->owner();

        $this->assertFalse($this->quote($freeOwner, $free, $this->premium, 'yearly', 'GRATIS')['requires_payment']);

        $this->checkout($freeOwner, $free, $this->premium, 'yearly', 'GRATIS')
            ->assertCreated()
            ->assertJsonPath('settled', true)
            ->assertJsonPath('snap_token', null)
            ->assertJsonPath('invoice.status', 'paid')
            ->assertJsonPath('invoice.amount', 0);
        $this->assertSame(0, $this->snapCalls);

        $this->checkout($halfOwner, $half, $this->premium, 'yearly', 'SETENGAH')
            ->assertCreated()
            ->assertJsonPath('settled', false)
            ->assertJsonPath('invoice.status', 'pending');
        $this->assertSame(1, $this->snapCalls);

        $freeInvoice = Invoice::where('entity_id', $free->id)->sole();
        $subscription = Subscription::where('entity_id', $free->id)->sole();
        $this->assertSame($this->premium->id, $subscription->plan_id);
        $this->assertSame('active', $subscription->status);
        $this->assertSame($freeInvoice->id, $subscription->source_invoice_id);
        $this->assertSame(0, Payment::where('invoice_id', $freeInvoice->id)->count());
        $this->assertSame(
            $freeOwner->id,
            AuditLog::where('action', 'invoice.settled_by_discount')->where('subject_id', $freeInvoice->id)->value('actor_id')
        );

        $this->assertNull(Subscription::where('entity_id', $half->id)->first());
    }

    /**
     * Audit keamanan 2026-12-23: 6 checkout serentak satu entitas dengan kode
     * 100% menghasilkan DUA aktivasi, karena invoice terbit di satu transaksi
     * dan dilunasi di transaksi lain, jadi kunci baris kode sudah lepas saat
     * request kedua memeriksa "sudah dipakai". Race-nya tidak bisa diulang
     * di sini (satu koneksi), jadi yang dijaga adalah syaratnya: pelunasan
     * terjadi DI DALAM transaksi penerbitan. Pembanding: tingkat transaksi
     * test itu sendiri.
     */
    public function test_zero_invoice_is_settled_inside_the_issuing_transaction(): void
    {
        $this->code('GRATIS', 'percent', 100);
        [$entity, $owner] = $this->owner();

        $baseLevel = DB::transactionLevel();
        $probe = new \stdClass;
        $probe->level = null;
        $this->app->bind(ZeroAmountSettlementService::class, fn ($app) => new class($app->make(SubscriptionActivationService::class), $probe) extends ZeroAmountSettlementService
        {
            public function __construct(SubscriptionActivationService $activation, private \stdClass $probe)
            {
                parent::__construct($activation);
            }

            public function settle(Invoice $invoice, User $actor): Invoice
            {
                $this->probe->level = DB::transactionLevel();

                return parent::settle($invoice, $actor);
            }
        });

        $this->checkout($owner, $entity, $this->premium, 'yearly', 'GRATIS')->assertCreated()->assertJsonPath('settled', true);

        $this->assertNotNull($probe->level);
        $this->assertGreaterThan($baseLevel, $probe->level, 'Invoice Rp0 dilunasi di luar transaksi yang menerbitkannya: kunci kode sudah lepas.');
    }

    public function test_free_activation_by_discount_leaves_verification_alone(): void
    {
        $this->code('GRATIS', 'percent', 100);
        [$entity, $owner] = $this->owner();
        $verification = EntityVerification::create(['entity_id' => $entity->id, 'status' => 'unverified', 'submitted_at' => now()]);

        $this->checkout($owner, $entity, $this->premium, 'yearly', 'GRATIS')->assertCreated()->assertJsonPath('settled', true);

        $this->assertSame('active', Subscription::where('entity_id', $entity->id)->value('status'));
        $this->assertSame('unverified', $verification->fresh()->status);
    }

    public function test_settlement_refuses_anything_but_a_pending_zero_invoice_with_a_discount(): void
    {
        $code = $this->code('GRATIS', 'percent', 100);
        [$entity, $owner] = $this->owner();
        $settlement = app(ZeroAmountSettlementService::class);

        $base = [
            'entity_id' => $entity->id, 'plan_id' => $this->premium->id, 'plan_name_snapshot' => 'Premium',
            'billing_period_snapshot' => 'yearly', 'status' => 'pending',
        ];
        $unpaid = Invoice::factory()->create($base + ['amount' => 500000]);
        $zeroWithoutCode = Invoice::factory()->create($base + ['amount' => 0]);
        $valid = Invoice::factory()->create($base + [
            'amount' => 0, 'discount_code_id' => $code->id, 'discount_code_snapshot' => 'GRATIS', 'discount_amount' => 500000,
        ]);

        foreach ([$unpaid, $zeroWithoutCode] as $invoice) {
            try {
                $settlement->settle($invoice, $owner);
                $this->fail("Invoice {$invoice->amount} tanpa kode diselesaikan tanpa pembayaran.");
            } catch (LogicException) {
                $this->assertSame('pending', $invoice->fresh()->status);
            }
        }

        $this->assertSame('paid', $settlement->settle($valid, $owner)->status);

        // Kedua kalinya ditolak: tidak ada aktivasi ganda.
        $this->expectException(LogicException::class);
        $settlement->settle($valid, $owner);
    }

    public function test_quotes_with_a_code_are_rate_limited_per_account(): void
    {
        [$entity, $owner] = $this->owner();
        [$other, $otherOwner] = $this->owner();

        for ($i = 0; $i < 30; $i++) {
            $this->as($owner)->getJson("/api/entities/{$entity->ulid}/checkout-quotes?code=TEBAK{$i}")->assertUnprocessable();
        }

        $this->as($owner)->getJson("/api/entities/{$entity->ulid}/checkout-quotes?code=TEBAK31")->assertStatus(429);
        $this->as($otherOwner)->getJson("/api/entities/{$other->ulid}/checkout-quotes")->assertOk();
    }
}
