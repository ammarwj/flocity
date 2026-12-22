<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\PlatformRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Halaman Transaksi admin (`/admin/transaksi`): entitas per baris,
 * pencarian order id / transaction id, dan riwayat kejadian di detail
 * invoice. Gate `payments.view` sendiri sudah diuji di
 * `InvoiceAndPaymentHistoryTest`; yang diuji di sini bentuk data, dan
 * setiap test memakai minimal DUA transaksi (CLAUDE.md Phase 4: baris
 * pertama yang benar tidak membuktikan baris kedua benar).
 */
class AdminTransactionListTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        $role = PlatformRole::factory()->create(['slug' => 'admin_'.Str::random(6)]);
        $user = User::factory()->create(['platform_role_id' => $role->id]);

        $permission = Permission::firstOrCreate(
            ['slug' => 'payments.view'],
            ['scope' => 'platform', 'description' => 'x']
        );

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'platform',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);

        return $user;
    }

    private function requestAs(User $user): static
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user));
    }

    /** @return array{0: Invoice, 1: Payment} */
    private function transactionFor(string $entityName, string $number, string $transactionId): array
    {
        $entity = Entity::factory()->create(['name' => $entityName]);
        $invoice = Invoice::factory()->create([
            'entity_id' => $entity->id,
            'plan_id' => Plan::factory()->create()->id,
            'number' => $number,
        ]);
        $payment = Payment::factory()->forInvoice($invoice)->create([
            'gateway_transaction_id' => $transactionId,
        ]);

        return [$invoice, $payment];
    }

    public function test_each_row_carries_the_entity_of_its_own_invoice(): void
    {
        $this->transactionFor('Warung Satu', 'INV-202612-AAAA1111', 'trx-a');
        $this->transactionFor('Sekolah Dua', 'INV-202612-BBBB2222', 'trx-b');

        $rows = collect($this->requestAs($this->staff())->getJson('/api/admin/payments')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->json('data'))
            ->mapWithKeys(fn ($row) => [$row['gateway_order_id'] => $row['entity']['name']]);

        $this->assertSame('Warung Satu', $rows['INV-202612-AAAA1111']);
        $this->assertSame('Sekolah Dua', $rows['INV-202612-BBBB2222']);
    }

    public function test_search_matches_part_of_order_id_or_exact_transaction_id_only(): void
    {
        $this->transactionFor('Warung Satu', 'INV-202612-AAAA1111', '11111111-aaaa-4aaa-8aaa-111111111111');
        $this->transactionFor('Sekolah Dua', 'INV-202612-BBBB2222', '22222222-bbbb-4bbb-8bbb-222222222222');
        $staff = $this->staff();

        $this->requestAs($staff)->getJson('/api/admin/payments?q=aaaa1111')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.gateway_order_id', 'INV-202612-AAAA1111');

        $this->requestAs($staff)->getJson('/api/admin/payments?q=22222222-bbbb-4bbb-8bbb-222222222222')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.gateway_order_id', 'INV-202612-BBBB2222');

        // Potongan transaction id tidak dicocokkan (hanya persis).
        $this->requestAs($staff)->getJson('/api/admin/payments?q=22222222-bbbb')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Wildcard LIKE dari input di-escape: `%` bukan "semua baris".
        $this->requestAs($staff)->getJson('/api/admin/payments?q=%25')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_invoice_detail_history_is_its_own_and_hides_internal_ids(): void
    {
        [$invoiceA] = $this->transactionFor('Warung Satu', 'INV-202612-AAAA1111', 'trx-a');
        [$invoiceB] = $this->transactionFor('Sekolah Dua', 'INV-202612-BBBB2222', 'trx-b');
        $staff = $this->staff();

        AuditLog::record(actorId: $staff->id, actorType: 'user', action: 'invoice.issued',
            subjectType: 'invoice', subjectId: $invoiceA->id,
            changes: ['number' => $invoiceA->number, 'entity_id' => $invoiceA->entity_id]);
        AuditLog::record(actorId: null, actorType: 'system', action: 'payment.paid',
            subjectType: 'invoice', subjectId: $invoiceA->id,
            changes: ['transaction_status' => 'settlement', 'fraud_status' => 'accept']);
        AuditLog::record(actorId: null, actorType: 'system', action: 'payment.expired',
            subjectType: 'invoice', subjectId: $invoiceB->id,
            changes: ['transaction_status' => 'expire']);

        $response = $this->requestAs($staff)
            ->getJson("/api/admin/payments/invoices/{$invoiceA->ulid}")
            ->assertOk()
            ->assertJsonPath('data.entity.name', 'Warung Satu')
            ->assertJsonCount(2, 'data.history')
            ->assertJsonPath('data.history.0.action', 'invoice.issued')
            ->assertJsonPath('data.history.0.actor', $staff->name)
            ->assertJsonPath('data.history.1.action', 'payment.paid')
            ->assertJsonPath('data.history.1.actor', null)
            ->assertJsonPath('data.history.1.transaction_status', 'settlement');

        $this->assertArrayNotHasKey('changes', $response->json('data.history.0'));
        $this->assertArrayNotHasKey('entity_id', $response->json('data.history.0'));

        $this->requestAs($staff)
            ->getJson("/api/admin/payments/invoices/{$invoiceB->ulid}")
            ->assertOk()
            ->assertJsonPath('data.entity.name', 'Sekolah Dua')
            ->assertJsonCount(1, 'data.history')
            ->assertJsonPath('data.history.0.action', 'payment.expired');
    }
}
