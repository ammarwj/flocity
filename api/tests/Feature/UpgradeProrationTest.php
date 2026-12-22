<?php

namespace Tests\Feature;

use App\Console\Commands\ExpireSubscriptions;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\MidtransSnapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Upgrade prorata (keputusan user 2026-12-23): kredit = nominal DIBAYAR x
 * sisa waktu / panjang periode; kredit >= harga tujuan tidak ditawarkan;
 * paket baru periode penuh sejak bayar.
 *
 * Setiap test MEMBANDINGKAN dua keadaan. "Upgrade memotong harga" saja
 * akan hijau walau kredit dihitung dari harga paket hari ini, dari
 * invoice yang salah, atau diberikan juga untuk perpanjangan.
 */
class UpgradeProrationTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_KEY = 'SB-Mid-server-KUNCI-UJI-BUKAN-RAHASIA';

    private Plan $basic;

    private Plan $premium;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('midtrans.server_key', self::SERVER_KEY);
        Carbon::setTestNow('2026-12-23 10:00:00');

        $this->mock(MidtransSnapService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('token')->andReturn([
                'snap_token' => 'snap-token-palsu',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/palsu',
            ]);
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

    private function ownerFor(Entity $entity): User
    {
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

        return $user;
    }

    /**
     * Entitas berlangganan Basic tahunan yang dibayar `$paid`, mulai
     * `$daysAgo` hari lalu dan berakhir 365 hari sesudah mulai.
     *
     * @return array{0: Entity, 1: User, 2: Subscription}
     */
    private function basicYearlySubscriber(int $paid = 200000, int $daysAgo = 65, bool $withSource = true): array
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);
        $startedAt = now()->subDays($daysAgo);

        $invoice = Invoice::factory()->create([
            'entity_id' => $entity->id,
            'plan_id' => $this->basic->id,
            'plan_name_snapshot' => 'Basic',
            'billing_period_snapshot' => 'yearly',
            'amount' => $paid,
            'status' => 'paid',
            'paid_at' => $startedAt,
        ]);

        $subscription = Subscription::create([
            'entity_id' => $entity->id,
            'plan_id' => $this->basic->id,
            'status' => 'active',
            'billing_period' => 'yearly',
            'started_at' => $startedAt,
            'ends_at' => $startedAt->copy()->addDays(365),
            'source_invoice_id' => $withSource ? $invoice->id : null,
        ]);

        return [$entity, $owner, $subscription];
    }

    private function as(User $user): static
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user));
    }

    private function checkout(User $user, Entity $entity, Plan $plan, string $period): TestResponse
    {
        return $this->as($user)->postJson("/api/entities/{$entity->ulid}/checkout", [
            'plan' => $plan->ulid,
            'billing_period' => $period,
        ]);
    }

    /** @return array<string, mixed> */
    private function quote(User $user, Entity $entity, Plan $plan, string $period): array
    {
        $rows = $this->as($user)->getJson("/api/entities/{$entity->ulid}/checkout-quotes")->assertOk()->json('data');

        return collect($rows)->first(fn ($row) => $row['plan']['slug'] === $plan->slug && $row['billing_period'] === $period);
    }

    public function test_upgrade_credit_is_paid_amount_times_remaining_time_and_missing_source_gets_none(): void
    {
        [$withSource, $ownerA] = $this->basicYearlySubscriber();
        [$withoutSource, $ownerB] = $this->basicYearlySubscriber(withSource: false);

        // 300 dari 365 hari tersisa: floor(200000 x 300/365) = 164383.
        $this->checkout($ownerA, $withSource, $this->premium, 'yearly')->assertCreated();
        $this->checkout($ownerB, $withoutSource, $this->premium, 'yearly')->assertCreated();

        $a = Invoice::where('entity_id', $withSource->id)->where('status', 'pending')->firstOrFail();
        $b = Invoice::where('entity_id', $withoutSource->id)->where('status', 'pending')->firstOrFail();

        $this->assertSame(164383, $a->credit_amount);
        $this->assertSame(500000, $a->list_price_snapshot);
        $this->assertSame(500000 - 164383, $a->amount);
        $this->assertSame('Sisa paket Basic tahunan, 300 dari 365 hari', $a->credit_description_snapshot);
        $this->assertSame($a->amount, Payment::where('invoice_id', $a->id)->value('amount'));

        $this->assertSame(0, $b->credit_amount);
        $this->assertSame(500000, $b->amount);
    }

    public function test_credit_follows_what_was_paid_not_todays_plan_price(): void
    {
        [$entity, $owner] = $this->basicYearlySubscriber();
        $before = $this->quote($owner, $entity, $this->premium, 'yearly');

        $this->basic->update(['price_yearly' => 300000]); // tetap di bawah Premium, jadi tetap upgrade
        $after = $this->quote($owner, $entity, $this->premium, 'yearly');

        $this->assertSame(164383, $before['credit_amount']);
        $this->assertSame($before['credit_amount'], $after['credit_amount']);
    }

    public function test_combination_where_credit_covers_the_price_is_not_offered_but_yearly_is(): void
    {
        [$entity, $owner] = $this->basicYearlySubscriber();

        $monthly = $this->quote($owner, $entity, $this->premium, 'monthly');
        $yearly = $this->quote($owner, $entity, $this->premium, 'yearly');

        $this->assertFalse($monthly['available']);
        $this->assertSame(0, $monthly['amount_due']);
        $this->assertTrue($yearly['available']);

        $this->checkout($owner, $entity, $this->premium, 'monthly')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('billing_period');
        $this->assertSame(0, Invoice::where('entity_id', $entity->id)->where('status', 'pending')->count());

        $this->checkout($owner, $entity, $this->premium, 'yearly')->assertCreated();
    }

    public function test_renewing_the_same_plan_gets_no_credit_while_upgrading_does(): void
    {
        [$entity, $owner] = $this->basicYearlySubscriber();

        $renewal = $this->quote($owner, $entity, $this->basic, 'yearly');
        $upgrade = $this->quote($owner, $entity, $this->premium, 'yearly');

        $this->assertFalse($renewal['is_upgrade']);
        $this->assertSame(0, $renewal['credit_amount']);
        $this->assertSame(200000, $renewal['amount_due']);

        $this->assertTrue($upgrade['is_upgrade']);
        $this->assertSame(164383, $upgrade['credit_amount']);
    }

    public function test_grace_subscription_has_no_credit_left_while_active_one_does(): void
    {
        [$graceEntity, $graceOwner, $grace] = $this->basicYearlySubscriber(daysAgo: 366);
        $grace->update(['status' => 'grace']);
        [$activeEntity, $activeOwner] = $this->basicYearlySubscriber();

        $this->assertSame(0, $this->quote($graceOwner, $graceEntity, $this->premium, 'yearly')['credit_amount']);
        $this->assertSame(164383, $this->quote($activeOwner, $activeEntity, $this->premium, 'yearly')['credit_amount']);
    }

    public function test_paid_upgrade_starts_a_full_period_and_becomes_the_next_credit_source(): void
    {
        [$entity, $owner, $subscription] = $this->basicYearlySubscriber();
        $this->checkout($owner, $entity, $this->premium, 'yearly')->assertCreated();
        $invoice = Invoice::where('entity_id', $entity->id)->where('status', 'pending')->firstOrFail();

        $gross = number_format($invoice->amount, 2, '.', '');
        $this->postJson('/api/webhooks/midtrans', [
            'order_id' => $invoice->number,
            'status_code' => '200',
            'gross_amount' => $gross,
            'transaction_status' => 'settlement',
            'transaction_id' => 'trx-upgrade-1',
            'payment_type' => 'bank_transfer',
            'fraud_status' => 'accept',
            'signature_key' => hash('sha512', $invoice->number.'200'.$gross.self::SERVER_KEY),
        ])->assertOk();

        $subscription->refresh();
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame($this->premium->id, $subscription->plan_id);
        $this->assertSame($invoice->id, $subscription->source_invoice_id);
        $this->assertTrue($subscription->ends_at->equalTo(now()->addYear()));
    }

    public function test_scheduled_downgrade_applied_without_invoice_clears_credit_source(): void
    {
        [$entity, $owner, $subscription] = $this->premiumYearlyWithScheduledBasic();
        [$control, $controlOwner] = $this->basicYearlySubscriber();

        Carbon::setTestNow(now()->addDays(400));
        Subscription::where('entity_id', $control->id)
            ->update(['started_at' => now()->subDays(65), 'ends_at' => now()->addDays(300)]);
        // Dua putaran: active -> grace, lalu grace -> paket terjadwal.
        $this->artisan(ExpireSubscriptions::class)->assertSuccessful();
        $this->artisan(ExpireSubscriptions::class)->assertSuccessful();

        $subscription->refresh();
        $this->assertSame($this->basic->id, $subscription->plan_id);
        $this->assertNull($subscription->source_invoice_id);
        $this->assertSame(0, $this->quote($owner, $entity, $this->premium, 'yearly')['credit_amount']);
        $this->assertGreaterThan(0, $this->quote($controlOwner, $control, $this->premium, 'yearly')['credit_amount']);
    }

    public function test_quotes_are_gated_like_checkout(): void
    {
        [$mine, $owner] = $this->basicYearlySubscriber();
        [$theirs] = $this->basicYearlySubscriber();

        $this->as($owner)->getJson("/api/entities/{$mine->ulid}/checkout-quotes")
            ->assertOk()
            ->assertJsonCount(4, 'data');
        $this->as($owner)->getJson("/api/entities/{$theirs->ulid}/checkout-quotes")->assertForbidden();
    }

    /** @return array{0: Entity, 1: User, 2: Subscription} */
    private function premiumYearlyWithScheduledBasic(): array
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);
        $startedAt = now()->subDays(10);

        $invoice = Invoice::factory()->create([
            'entity_id' => $entity->id, 'plan_id' => $this->premium->id, 'plan_name_snapshot' => 'Premium',
            'billing_period_snapshot' => 'yearly', 'amount' => 500000, 'status' => 'paid', 'paid_at' => $startedAt,
        ]);

        $subscription = Subscription::create([
            'entity_id' => $entity->id, 'plan_id' => $this->premium->id, 'scheduled_plan_id' => $this->basic->id,
            'status' => 'active', 'billing_period' => 'yearly', 'started_at' => $startedAt,
            'ends_at' => $startedAt->copy()->addDays(365), 'source_invoice_id' => $invoice->id,
        ]);

        return [$entity, $owner, $subscription];
    }
}
