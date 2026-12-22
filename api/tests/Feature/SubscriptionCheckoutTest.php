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
use App\Models\Subscription;
use App\Models\User;
use App\Services\MidtransSnapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Phase 2 Tahap 4a — `POST /api/entities/{ulid}/checkout` lewat HTTP
 * NYATA. `MidtransSnapService` di-mock: `composer test` tidak boleh
 * mengetuk Midtrans sungguhan, dan test yang butuh kredensial adalah
 * test yang di-skip di CI lalu lupa dijalankan.
 *
 * Pasangan pembanding yang wajib ada di sini
 * (docs/phase2-progress.md Tahap 4): isolasi antarentitas (403 vs 200),
 * izin per-anggota (403 vs 200), snapshot invoice, dan "halaman sukses
 * tidak menulis paid".
 */
class SubscriptionCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private function fakeSnap(): void
    {
        $this->mock(MidtransSnapService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('token')->andReturn([
                'snap_token' => 'snap-token-palsu',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/palsu',
            ]);
        });
    }

    private function subscriptionPermission(): Permission
    {
        return Permission::firstOrCreate(
            ['slug' => 'entity.subscription.manage'],
            ['scope' => 'entity', 'description' => 'Kelola langganan']
        );
    }

    /**
     * Owner DENGAN `entity.subscription.manage` (lantai role owner,
     * sama seperti seeder).
     */
    private function ownerFor(Entity $entity): User
    {
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $this->subscriptionPermission()->id,
            'created_at' => now(),
        ]);

        return $this->member($entity, $role);
    }

    /**
     * Operator TANPA izin langganan — role `operator` tidak punya
     * `entity.subscription.manage` di lantainya, dan owner belum
     * memberinya.
     */
    private function operatorFor(Entity $entity): User
    {
        $role = EntityRole::firstOrCreate(['slug' => 'operator'], ['name' => 'Operator']);

        // Permission-nya ADA di tabel; yang tidak ada adalah
        // pelekatannya ke role ini. Tanpa baris ini, 403-nya bisa
        // terjadi hanya karena slug permission tidak pernah dibuat —
        // dan itu 403 yang benar karena alasan yang salah.
        $this->subscriptionPermission();

        return $this->member($entity, $role);
    }

    private function member(Entity $entity, EntityRole $role): User
    {
        $user = User::factory()->create();

        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        return $user;
    }

    private function checkout(User $user, Entity $entity, Plan $plan, string $period = 'monthly'): TestResponse
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user))
            ->postJson("/api/entities/{$entity->ulid}/checkout", [
                'plan' => $plan->ulid,
                'billing_period' => $period,
            ]);
    }

    public function test_owner_checkout_issues_pending_invoice_with_snapshot_and_matching_payment_row(): void
    {
        $this->fakeSnap();

        $plan = Plan::factory()->create([
            'name' => 'Paket Lanjutan',
            'price_monthly' => 50000,
            'price_yearly' => 500000,
        ]);

        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $response = $this->checkout($owner, $entity, $plan);

        $response->assertCreated();
        $this->assertSame('snap-token-palsu', $response->json('snap_token'));

        $invoice = Invoice::firstOrFail();

        // SNAPSHOT: nama paket & nominal dibekukan di invoice.
        $this->assertSame('Paket Lanjutan', $invoice->plan_name_snapshot);
        $this->assertSame('monthly', $invoice->billing_period_snapshot);
        $this->assertSame(50000, $invoice->amount);
        $this->assertSame('pending', $invoice->status);
        $this->assertNull($invoice->paid_at);

        // Nomor invoice dapat dibaca manusia, berawalan asal Flocity
        // (merchant Midtrans dipakai bersama flo-event), lalu bulan terbit.
        $this->assertMatchesRegularExpression(
            '/^FC_INV_'.now()->format('Ym').'_[0-9A-Z]{10}$/',
            $invoice->number
        );

        // Response memakai `ulid`, dan TIDAK PERNAH membocorkan PK
        // auto-increment atau `plan_id` (kontrak §3).
        $this->assertSame($invoice->ulid, $response->json('invoice.id'));
        $this->assertNull($response->json('invoice.plan_id'));
        $this->assertNull($response->json('invoice.entity_id'));

        // Satu baris `payments` pending, `gateway_order_id` = nomor invoice.
        $payment = Payment::firstOrFail();
        $this->assertSame($invoice->number, $payment->gateway_order_id);
        $this->assertSame('pending', $payment->status);
        $this->assertSame(50000, $payment->amount);

        // Checkout TIDAK mengaktifkan langganan apa pun — itu hanya
        // webhook terverifikasi yang boleh (CLAUDE.md "Pembayaran").
        $this->assertSame(0, Subscription::count());
    }

    /**
     * `billing_period = yearly` membaca `price_yearly`, bukan menghitung
     * 12× atau 10× `price_monthly` (keputusan user 2026-12-09 poin 4:
     * pengali hidup di seeder saja).
     */
    public function test_yearly_checkout_reads_yearly_price_column_not_a_multiplier(): void
    {
        $this->fakeSnap();

        // 7× bulanan dengan sengaja: angka yang TIDAK bisa dihasilkan
        // pengali 10× maupun 12×.
        $plan = Plan::factory()->create(['price_monthly' => 50000, 'price_yearly' => 350000]);

        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $this->checkout($owner, $entity, $plan, 'yearly')->assertCreated();

        $invoice = Invoice::firstOrFail();
        $this->assertSame(350000, $invoice->amount);
        $this->assertSame('yearly', $invoice->billing_period_snapshot);

        // Periode satu TAHUN, bukan satu bulan.
        $this->assertSame(
            365,
            (int) round($invoice->period_start->diffInDays($invoice->period_end)),
        );
    }

    /**
     * ISOLASI (CLAUDE.md, PRD §14): akun A checkout untuk entitas milik
     * akun B → 403. PEMBANDING di test yang sama: entitasnya sendiri →
     * 201. Satu akun saja akan hijau walau Policy-nya tidak pernah
     * dieksekusi.
     */
    public function test_account_cannot_checkout_for_another_accounts_entity_but_can_for_its_own(): void
    {
        $this->fakeSnap();

        $plan = Plan::factory()->create(['price_monthly' => 20000]);

        $entityA = Entity::factory()->create();
        $entityB = Entity::factory()->create();

        $ownerA = $this->ownerFor($entityA);
        $this->ownerFor($entityB);

        // Entitas orang lain: 403, bukan 404 (konteks dashboard).
        $this->checkout($ownerA, $entityB, $plan)->assertStatus(403);

        // PEMBANDING: entitas sendiri lolos pada endpoint yang sama.
        $this->checkout($ownerA, $entityA, $plan)->assertCreated();

        // Tidak ada invoice yang terbit untuk entitas B.
        $this->assertSame(0, Invoice::where('entity_id', $entityB->id)->count());
        $this->assertSame(1, Invoice::where('entity_id', $entityA->id)->count());
    }

    /**
     * Anggota TANPA `entity.subscription.manage` vs owner, endpoint yang
     * sama → 403 vs 201.
     */
    public function test_member_without_subscription_permission_is_rejected_but_owner_is_not(): void
    {
        $this->fakeSnap();

        $plan = Plan::factory()->create(['price_monthly' => 20000]);
        $entity = Entity::factory()->create();

        $operator = $this->operatorFor($entity);
        $owner = $this->ownerFor($entity);

        $rejected = $this->checkout($operator, $entity, $plan);
        $rejected->assertStatus(403);
        // 403 IZIN tidak pernah menyebut `feature` — itu yang
        // membedakannya dari 403 batas paket (§0.4).
        $this->assertNull($rejected->json('feature'));

        $this->checkout($owner, $entity, $plan)->assertCreated();

        $this->assertSame(1, Invoice::count());
    }

    /**
     * Staf platform ber-`entities.manage` TETAP tidak bisa checkout atas
     * nama entitas orang lain — `SubscriptionPolicy` sengaja tanpa
     * `before()`. Membelanjakan uang orang lain bukan wewenang moderasi.
     */
    public function test_platform_staff_cannot_checkout_on_behalf_of_an_entity(): void
    {
        $this->fakeSnap();

        $plan = Plan::factory()->create(['price_monthly' => 20000]);
        $entity = Entity::factory()->create();

        $role = PlatformRole::factory()->create(['slug' => 'admin']);
        $staff = User::factory()->create(['platform_role_id' => $role->id]);

        $permission = Permission::firstOrCreate(
            ['slug' => 'entities.manage'],
            ['scope' => 'platform', 'description' => 'Kelola entitas']
        );
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'platform',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);

        $this->checkout($staff, $entity, $plan)->assertStatus(403);

        // PEMBANDING: owner entitas itu memang bisa — jadi 403 di atas
        // bukan karena endpoint/paketnya rusak.
        $owner = $this->ownerFor($entity);
        $this->checkout($owner, $entity, $plan)->assertCreated();
    }

    /**
     * Paket yang admin MATIKAN tidak bisa dibeli walau klien masih
     * menyimpan ulid-nya dari halaman harga lama → 422 memuat nama
     * field (§0.4).
     */
    public function test_inactive_plan_cannot_be_purchased(): void
    {
        $this->fakeSnap();

        $inactive = Plan::factory()->create(['is_active' => false, 'price_monthly' => 20000]);
        $active = Plan::factory()->create(['is_active' => true, 'price_monthly' => 20000]);

        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $this->checkout($owner, $entity, $inactive)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['plan']);

        $this->checkout($owner, $entity, $active)->assertCreated();
    }

    /**
     * Body checkout TIDAK bisa menentukan nominal. Field `amount` yang
     * menumpang diabaikan total — harga dibaca dari `plans`.
     */
    public function test_amount_smuggled_in_request_body_is_ignored(): void
    {
        $this->fakeSnap();

        $plan = Plan::factory()->create(['price_monthly' => 100000]);
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($owner))
            ->postJson("/api/entities/{$entity->ulid}/checkout", [
                'plan' => $plan->ulid,
                'billing_period' => 'monthly',
                'amount' => 1000,
                'gross_amount' => 1000,
                'price_monthly' => 1000,
            ])
            ->assertCreated();

        $this->assertSame(100000, Invoice::firstOrFail()->amount);
    }

    /**
     * "Halaman sukses tidak pernah menulis `paid`" (PRD §7.2) — sisi
     * API-nya: tidak ada endpoint selain webhook yang mengubah status.
     * Di sini: sesudah checkout, memanggil ulang endpoint yang ada
     * (termasuk checkout itu sendiri) tidak membuat invoice pertama
     * jadi `paid`.
     *
     * Pembanding penuh (webhook → paid) ada di `MidtransWebhookTest`.
     */
    public function test_invoice_stays_pending_without_a_webhook(): void
    {
        $this->fakeSnap();

        $plan = Plan::factory()->create(['price_monthly' => 20000]);
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $this->checkout($owner, $entity, $plan)->assertCreated();
        $first = Invoice::firstOrFail();

        // Pembacaan berulang + checkout kedua: tidak ada yang menulis
        // `paid` ke invoice pertama.
        $this->checkout($owner, $entity, $plan)->assertCreated();

        $this->assertSame('pending', $first->fresh()->status);
        $this->assertSame(0, Invoice::where('status', 'paid')->count());
        $this->assertSame(0, Subscription::count());
    }
}
