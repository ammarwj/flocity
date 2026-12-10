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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Unduh invoice sebagai PDF (`GET /api/invoices/{ulid}/pdf`), keputusan
 * user 2026-12-10. Gate SAMA dengan `InvoiceAndPaymentHistoryTest` —
 * `InvoicePolicy::view()`, tidak ada gate baru. Pola isolasi sama:
 * dua entitas, dua akun, satu gate, dua hasil berbeda.
 */
class InvoicePdfTest extends TestCase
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

    /**
     * dompdf (DejaVu Sans, font Type0) menulis teks di stream konten
     * sebagai string literal UTF-16BE, bukan ASCII polos — `grep`
     * ASCII terhadap raw bytes PDF tidak pernah cocok walau teksnya
     * benar-benar ada. Helper ini mencari kedua bentuk supaya assertion
     * tidak salah menuduh teks hilang.
     */
    private function assertPdfContains(string $needle, string $pdfBytes): void
    {
        $utf16 = mb_convert_encoding($needle, 'UTF-16BE', 'UTF-8');
        $this->assertTrue(
            str_contains($pdfBytes, $needle) || str_contains($pdfBytes, $utf16),
            "PDF tidak memuat teks: {$needle}"
        );
    }

    private function assertPdfNotContains(string $needle, string $pdfBytes): void
    {
        $utf16 = mb_convert_encoding($needle, 'UTF-16BE', 'UTF-8');
        $this->assertFalse(
            str_contains($pdfBytes, $needle) || str_contains($pdfBytes, $utf16),
            "PDF tidak boleh memuat teks: {$needle}"
        );
    }

    // ---------------------------------------------------------------
    // Owner entitas sendiri → 200, Content-Type pdf, magic byte %PDF
    // ---------------------------------------------------------------

    public function test_owner_can_download_own_invoice_pdf_with_correct_content_type_and_magic_bytes(): void
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);
        $plan = Plan::factory()->create();
        $invoice = $this->invoiceFor($entity, $plan);

        $response = $this->requestAs($owner)->get("/api/invoices/{$invoice->ulid}/pdf");

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('%PDF', substr($response->getContent(), 0, 4));
    }

    // ---------------------------------------------------------------
    // Isolasi antarentitas — pembanding wajib dengan test di atas
    // ---------------------------------------------------------------

    public function test_owner_cannot_download_pdf_of_another_entitys_invoice(): void
    {
        $entityA = Entity::factory()->create();
        $entityB = Entity::factory()->create();
        $ownerA = $this->ownerFor($entityA);
        $this->ownerFor($entityB);

        $plan = Plan::factory()->create();
        $invoiceB = $this->invoiceFor($entityB, $plan);

        $this->requestAs($ownerA)
            ->get("/api/invoices/{$invoiceB->ulid}/pdf")
            ->assertStatus(403);
    }

    // ---------------------------------------------------------------
    // Staf platform payments.view vs tanpa izin
    // ---------------------------------------------------------------

    public function test_platform_staff_with_payments_view_can_download_pdf_but_without_it_cannot(): void
    {
        $entity = Entity::factory()->create();
        $this->ownerFor($entity);
        $plan = Plan::factory()->create();
        $invoice = $this->invoiceFor($entity, $plan);

        $staffWithout = $this->platformStaffWith(null);
        $staffWith = $this->platformStaffWith('payments.view');

        $this->requestAs($staffWithout)
            ->get("/api/invoices/{$invoice->ulid}/pdf")
            ->assertStatus(403);

        $response = $this->requestAs($staffWith)->get("/api/invoices/{$invoice->ulid}/pdf");
        $response->assertOk();
        $this->assertSame('%PDF', substr($response->getContent(), 0, 4));
    }

    // ---------------------------------------------------------------
    // User biasa tanpa hak apa pun → 403
    // ---------------------------------------------------------------

    public function test_user_without_any_relation_to_invoice_is_forbidden(): void
    {
        $entity = Entity::factory()->create();
        $this->ownerFor($entity);
        $plan = Plan::factory()->create();
        $invoice = $this->invoiceFor($entity, $plan);

        $stranger = User::factory()->create();

        $this->requestAs($stranger)
            ->get("/api/invoices/{$invoice->ulid}/pdf")
            ->assertStatus(403);
    }

    // ---------------------------------------------------------------
    // Snapshot: harga paket berubah SESUDAH invoice dibuat, PDF lama
    // tetap menyebut nominal snapshot
    // ---------------------------------------------------------------

    public function test_pdf_amount_does_not_change_after_plan_price_is_updated(): void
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

        // Admin menaikkan harga paket SESUDAH invoice dibuat.
        $plan->update(['price_monthly' => 999000, 'name' => 'Paket Lanjutan (Baru)']);

        $response = $this->requestAs($owner)->get("/api/invoices/{$invoice->ulid}/pdf");
        $response->assertOk();

        $content = $response->getContent();
        $this->assertPdfContains('Rp50.000', $content);
        $this->assertPdfNotContains('Rp999.000', $content);
    }

    // ---------------------------------------------------------------
    // raw_response / data sensitif tidak pernah masuk ke body PDF
    // ---------------------------------------------------------------

    public function test_pdf_body_never_contains_raw_response_or_sensitive_values(): void
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);
        $plan = Plan::factory()->create();
        $invoice = $this->invoiceFor($entity, $plan);

        Payment::factory()->forInvoice($invoice)->create([
            'raw_response' => ['card_number' => '4111111111111111', 'phone' => '0800000000'],
        ]);

        $response = $this->requestAs($owner)->get("/api/invoices/{$invoice->ulid}/pdf");
        $response->assertOk();

        $content = $response->getContent();
        $this->assertStringNotContainsString('raw_response', $content);
        $this->assertStringNotContainsString('4111111111111111', $content);
        $this->assertStringNotContainsString('0800000000', $content);
    }

    // ---------------------------------------------------------------
    // Status pending vs paid → label Indonesia berbeda di body PDF
    // ---------------------------------------------------------------

    public function test_pdf_shows_different_indonesian_status_label_for_pending_and_paid(): void
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);
        $plan = Plan::factory()->create();

        $pendingInvoice = $this->invoiceFor($entity, $plan, ['status' => 'pending', 'paid_at' => null]);
        $paidInvoice = $this->invoiceFor($entity, $plan, ['status' => 'paid', 'paid_at' => now()]);

        $pendingContent = $this->requestAs($owner)
            ->get("/api/invoices/{$pendingInvoice->ulid}/pdf")
            ->assertOk()
            ->getContent();

        $paidContent = $this->requestAs($owner)
            ->get("/api/invoices/{$paidInvoice->ulid}/pdf")
            ->assertOk()
            ->getContent();

        $this->assertPdfContains('Menunggu pembayaran', $pendingContent);
        $this->assertPdfNotContains('Menunggu pembayaran', $paidContent);

        $this->assertPdfContains('Lunas', $paidContent);
        $this->assertPdfNotContains('Menunggu pembayaran', $paidContent);
    }
}
