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
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Phase 2 Tahap 7 — invoice, pembayaran, dan riwayat langganan,
 * READ-ONLY, lewat HTTP NYATA. Pola isolasi & izin sama dengan
 * `SubscriptionCheckoutTest`/`SubscriptionChangeTest`: dua entitas, dua
 * akun, satu gate, dua hasil berbeda.
 */
class InvoiceAndPaymentHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function subscriptionPermission(): Permission
    {
        return Permission::firstOrCreate(
            ['slug' => 'entity.subscription.manage'],
            ['scope' => 'entity', 'description' => 'Kelola langganan']
        );
    }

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
     * Operator TANPA `entity.subscription.manage` — role `operator`
     * tidak punya izin itu di lantainya, dan owner belum memberinya.
     */
    private function operatorFor(Entity $entity): User
    {
        $role = EntityRole::firstOrCreate(['slug' => 'operator'], ['name' => 'Operator']);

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

    private function platformStaffWith(?string $permissionSlug): User
    {
        $role = PlatformRole::factory()->create(['slug' => 'admin_'.Str::random(6)]);
        $user = User::factory()->create(['platform_role_id' => $role->id]);

        if ($permissionSlug !== null) {
            $permission = Permission::firstOrCreate(
                ['slug' => $permissionSlug],
                ['scope' => 'platform', 'description' => 'x']
            );

            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $role->id,
                'role_scope' => 'platform',
                'permission_id' => $permission->id,
                'created_at' => now(),
            ]);
        }

        return $user;
    }

    private function requestAs(User $user): static
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user));
    }

    private function invoiceFor(Entity $entity, Plan $plan, array $overrides = []): Invoice
    {
        return Invoice::factory()->create($overrides + [
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);
    }

    // ---------------------------------------------------------------
    // Isolasi antarentitas — daftar invoice
    // ---------------------------------------------------------------

    public function test_owner_cannot_list_invoices_of_another_entity_but_can_list_its_own(): void
    {
        $entityA = Entity::factory()->create();
        $entityB = Entity::factory()->create();
        $ownerA = $this->ownerFor($entityA);
        $this->ownerFor($entityB);

        $plan = Plan::factory()->create();
        $this->invoiceFor($entityA, $plan);
        $this->invoiceFor($entityB, $plan);

        $this->requestAs($ownerA)
            ->getJson("/api/entities/{$entityB->ulid}/invoices")
            ->assertForbidden();

        $this->requestAs($ownerA)
            ->getJson("/api/entities/{$entityA->ulid}/invoices")
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    // ---------------------------------------------------------------
    // Isolasi antarentitas — detail invoice
    // ---------------------------------------------------------------

    public function test_owner_cannot_open_invoice_of_another_entity_but_can_open_its_own(): void
    {
        $entityA = Entity::factory()->create();
        $entityB = Entity::factory()->create();
        $ownerA = $this->ownerFor($entityA);
        $this->ownerFor($entityB);

        $plan = Plan::factory()->create();
        $invoiceA = $this->invoiceFor($entityA, $plan);
        $invoiceB = $this->invoiceFor($entityB, $plan);

        $this->requestAs($ownerA)
            ->getJson("/api/invoices/{$invoiceB->ulid}")
            ->assertStatus(403);

        $this->requestAs($ownerA)
            ->getJson("/api/invoices/{$invoiceA->ulid}")
            ->assertOk()
            ->assertJsonPath('data.id', $invoiceA->ulid);
    }

    // ---------------------------------------------------------------
    // Izin per-anggota — operator tanpa izin vs owner
    // ---------------------------------------------------------------

    public function test_operator_without_permission_is_forbidden_on_invoice_list_but_owner_is_allowed(): void
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);
        $operator = $this->operatorFor($entity);

        $plan = Plan::factory()->create();
        $this->invoiceFor($entity, $plan);

        $this->requestAs($operator)
            ->getJson("/api/entities/{$entity->ulid}/invoices")
            ->assertForbidden();

        $this->requestAs($owner)
            ->getJson("/api/entities/{$entity->ulid}/invoices")
            ->assertOk();
    }

    public function test_operator_without_permission_is_forbidden_on_invoice_detail_but_owner_is_allowed(): void
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);
        $operator = $this->operatorFor($entity);

        $plan = Plan::factory()->create();
        $invoice = $this->invoiceFor($entity, $plan);

        $this->requestAs($operator)
            ->getJson("/api/invoices/{$invoice->ulid}")
            ->assertForbidden();

        $this->requestAs($owner)
            ->getJson("/api/invoices/{$invoice->ulid}")
            ->assertOk();
    }

    // ---------------------------------------------------------------
    // Staf platform payments.view vs tanpa, + pembanding owner entitas
    // ---------------------------------------------------------------

    public function test_platform_staff_with_payments_view_can_open_any_invoice_but_without_it_cannot(): void
    {
        $entity = Entity::factory()->create();
        $this->ownerFor($entity);

        $plan = Plan::factory()->create();
        $invoice = $this->invoiceFor($entity, $plan);

        $staffWithout = $this->platformStaffWith(null);
        $staffWith = $this->platformStaffWith('payments.view');

        $this->requestAs($staffWithout)
            ->getJson("/api/invoices/{$invoice->ulid}")
            ->assertStatus(403);

        $this->requestAs($staffWith)
            ->getJson("/api/invoices/{$invoice->ulid}")
            ->assertOk()
            ->assertJsonPath('data.id', $invoice->ulid);
    }

    public function test_platform_staff_with_payments_view_can_list_admin_payments_but_without_it_cannot(): void
    {
        $entity = Entity::factory()->create();
        $plan = Plan::factory()->create();
        $invoice = $this->invoiceFor($entity, $plan);
        Payment::factory()->forInvoice($invoice)->create();

        $staffWithout = $this->platformStaffWith(null);
        $staffWith = $this->platformStaffWith('payments.view');

        $this->requestAs($staffWithout)
            ->getJson('/api/admin/payments')
            ->assertForbidden();

        $this->requestAs($staffWith)
            ->getJson('/api/admin/payments')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    /**
     * Pembanding KETIGA yang diwajibkan tugas: owner entitas (BUKAN
     * staf platform) di endpoint ADMIN → 403 dengan PESAN MIDDLEWARE
     * `platform.staff`, bukan pesan Policy generik. `EnsurePlatformStaff`
     * pernah bisa dikosongkan tanpa memerahkan test apa pun (CLAUDE.md,
     * temuan audit Phase 1) — meng-assert status saja tidak menangkap
     * itu, karena Policy di belakangnya juga menjawab 403.
     */
    public function test_entity_owner_hits_platform_staff_middleware_message_on_admin_payments_endpoint(): void
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $this->requestAs($owner)
            ->getJson('/api/admin/payments')
            ->assertForbidden()
            ->assertJsonPath('message', 'Hanya staf platform yang dapat mengakses area ini.');
    }

    // ---------------------------------------------------------------
    // raw_response tidak pernah keluar — assert key ABSEN
    // ---------------------------------------------------------------

    public function test_invoice_response_never_contains_raw_response_key(): void
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $plan = Plan::factory()->create();
        $invoice = $this->invoiceFor($entity, $plan);
        Payment::factory()->forInvoice($invoice)->create([
            'raw_response' => ['card_number' => '4111111111111111', 'phone' => '0800000000'],
        ]);

        $response = $this->requestAs($owner)->getJson("/api/invoices/{$invoice->ulid}");

        $response->assertOk();
        $this->assertArrayNotHasKey('raw_response', $response->json('data'));
        $this->assertStringNotContainsString('4111111111111111', $response->getContent());
    }

    public function test_admin_payment_list_response_never_contains_raw_response_key(): void
    {
        $entity = Entity::factory()->create();
        $plan = Plan::factory()->create();
        $invoice = $this->invoiceFor($entity, $plan);
        Payment::factory()->forInvoice($invoice)->create([
            'raw_response' => ['card_number' => '4111111111111111'],
        ]);

        $staff = $this->platformStaffWith('payments.view');

        $response = $this->requestAs($staff)->getJson('/api/admin/payments');

        $response->assertOk();
        $this->assertArrayNotHasKey('raw_response', $response->json('data.0'));
        $this->assertStringNotContainsString('4111111111111111', $response->getContent());
    }

    public function test_admin_invoice_detail_response_never_contains_raw_response_key(): void
    {
        $entity = Entity::factory()->create();
        $plan = Plan::factory()->create();
        $invoice = $this->invoiceFor($entity, $plan);
        Payment::factory()->forInvoice($invoice)->create([
            'raw_response' => ['card_number' => '4111111111111111'],
        ]);

        $staff = $this->platformStaffWith('payments.view');

        $response = $this->requestAs($staff)->getJson("/api/admin/payments/invoices/{$invoice->ulid}");

        $response->assertOk();
        $payments = $response->json('data.payments');
        $this->assertArrayNotHasKey('raw_response', $payments[0]);
        $this->assertStringNotContainsString('4111111111111111', $response->getContent());
    }

    // ---------------------------------------------------------------
    // Tidak ada rute untuk menulis status jadi paid → 404, bukan 403
    // ---------------------------------------------------------------

    public function test_admin_cannot_set_invoice_to_paid_because_the_route_does_not_exist(): void
    {
        $entity = Entity::factory()->create();
        $plan = Plan::factory()->create();
        $invoice = $this->invoiceFor($entity, $plan);

        $staff = $this->platformStaffWith('payments.view');

        // Kedua path ini (`/api/admin/payments/invoices/{ulid}` dan
        // `/api/invoices/{ulid}`) HANYA punya handler GET (lihat
        // routes/api.php) — tidak ada rute PUT/PATCH yang bisa ditolak
        // gate-nya. Laravel membalas 405 Method Not Allowed untuk verb
        // yang tidak terdaftar di path yang ADA, bukan 403: rute yang
        // ADA tapi ditolak gate adalah rute yang nanti seseorang buka
        // gate-nya — rute yang TIDAK ADA sama sekali tidak bisa dibuka
        // siapa pun tanpa menulis kode baru.
        $this->requestAs($staff)
            ->putJson("/api/admin/payments/invoices/{$invoice->ulid}", ['status' => 'paid'])
            ->assertStatus(405);

        $this->requestAs($staff)
            ->patchJson("/api/invoices/{$invoice->ulid}", ['status' => 'paid'])
            ->assertStatus(405);
    }

    // ---------------------------------------------------------------
    // Snapshot: harga paket berubah SESUDAH dibayar, invoice lama tetap
    // ---------------------------------------------------------------

    public function test_invoice_amount_and_plan_name_do_not_change_after_plan_price_is_updated(): void
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $plan = Plan::factory()->create(['name' => 'Paket Lanjutan', 'price_monthly' => 50000]);
        $invoice = $this->invoiceFor($entity, $plan, [
            'plan_name_snapshot' => 'Paket Lanjutan',
            'amount' => 50000,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        // Admin menaikkan harga paket SESUDAH invoice dibayar.
        $plan->update(['price_monthly' => 999000, 'name' => 'Paket Lanjutan (Baru)']);

        $response = $this->requestAs($owner)->getJson("/api/invoices/{$invoice->ulid}");

        $response->assertOk();
        $this->assertSame(50000, $response->json('data.amount'));
        $this->assertSame('Paket Lanjutan', $response->json('data.plan_name'));
    }

    // ---------------------------------------------------------------
    // Riwayat langganan: beberapa perubahan, urutan deterministik, isolasi
    // ---------------------------------------------------------------

    public function test_subscription_history_shows_all_rows_in_deterministic_order_and_is_isolated_per_entity(): void
    {
        $entityA = Entity::factory()->create();
        $entityB = Entity::factory()->create();
        $ownerA = $this->ownerFor($entityA);
        $this->ownerFor($entityB);

        $planFree = Plan::factory()->create(['slug' => 'free-'.Str::random(6)]);
        $planBasic = Plan::factory()->create(['slug' => 'basic-'.Str::random(6)]);
        $planAdvance = Plan::factory()->create(['slug' => 'advance-'.Str::random(6)]);

        $this->writeHistoryRow($entityA, null, $planBasic, 'upgrade', $ownerA, now()->subDays(10));
        $this->writeHistoryRow($entityA, $planBasic, $planAdvance, 'upgrade', $ownerA, now()->subDays(5));
        $this->writeHistoryRow($entityA, $planAdvance, $planBasic, 'downgrade', $ownerA, now()->subDay());

        // Baris entitas LAIN — tidak boleh bocor ke daftar entitas A.
        $this->writeHistoryRow($entityB, null, $planFree, 'upgrade', null, now());

        $response = $this->requestAs($ownerA)->getJson("/api/entities/{$entityA->ulid}/subscription/history");

        $response->assertOk()->assertJsonCount(3, 'data');

        // Deterministik: terbaru dulu.
        $reasons = array_column($response->json('data'), 'reason');
        $this->assertSame(['downgrade', 'upgrade', 'upgrade'], $reasons);
    }

    public function test_subscription_history_of_another_entity_is_forbidden_but_own_is_allowed(): void
    {
        $entityA = Entity::factory()->create();
        $entityB = Entity::factory()->create();
        $ownerA = $this->ownerFor($entityA);
        $this->ownerFor($entityB);

        $plan = Plan::factory()->create();
        $this->writeHistoryRow($entityB, null, $plan, 'upgrade', null, now());

        $this->requestAs($ownerA)
            ->getJson("/api/entities/{$entityB->ulid}/subscription/history")
            ->assertForbidden();

        $this->requestAs($ownerA)
            ->getJson("/api/entities/{$entityA->ulid}/subscription/history")
            ->assertOk();
    }

    private function writeHistoryRow(
        Entity $entity,
        ?Plan $from,
        Plan $to,
        string $reason,
        ?User $actor,
        Carbon $createdAt,
    ): void {
        DB::table('subscription_history')->insert([
            'ulid' => (string) Str::ulid(),
            'entity_id' => $entity->id,
            'from_plan_id' => $from?->id,
            'to_plan_id' => $to->id,
            'reason' => $reason,
            'changed_by' => $actor?->id,
            'created_at' => $createdAt,
        ]);
    }
}
