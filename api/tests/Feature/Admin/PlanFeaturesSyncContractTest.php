<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Feature;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\PlatformRole;
use App\Models\User;
use App\Services\PermissionOverrideService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Tahap 3 (docs/phase2-progress.md) — bagian `PlanConfigurationTest`
 * yang BELUM tertutup, diminta `qa` eksplisit sesudah bug editor fitur web
 * (lihat laporan tugas): sync sebagai REPLACE bukan MERGE, `value: null`
 * vs `value: 0` untuk fitur limit, `value` pada fitur boolean, feature key
 * yang tidak ada di tabel `features`, dan audit log beraktor untuk
 * store/update paket + sync fitur dengan DUA admin berbeda.
 *
 * Tidak menduplikasi `PlanConfigurationTest.php` — delapan test di sana
 * tetap tidak disentuh.
 */
class PlanFeaturesSyncContractTest extends TestCase
{
    use RefreshDatabase;

    private function adminWithPlansManage(string $email): User
    {
        $super = PlatformRole::query()->where('slug', 'super_admin')->first()
            ?? PlatformRole::factory()->create(['slug' => 'super_admin']);
        $adminRole = PlatformRole::query()->where('slug', 'admin')->first()
            ?? PlatformRole::factory()->create(['slug' => 'admin']);

        Permission::firstOrCreate(
            ['slug' => 'plans.manage'],
            ['scope' => 'platform', 'description' => 'Mengubah paket, harga, fitur, dan batas']
        );
        Permission::firstOrCreate(
            ['slug' => 'plans.view'],
            ['scope' => 'platform', 'description' => 'Melihat daftar paket, fitur, dan batas']
        );

        $superUser = User::factory()->create(['platform_role_id' => $super->id]);
        $admin = User::factory()->create(['platform_role_id' => $adminRole->id, 'email' => $email]);

        app(PermissionOverrideService::class)->setPlatformPermission(
            $superUser, $admin, 'plans.manage', 'grant'
        );
        app(PermissionOverrideService::class)->setPlatformPermission(
            $superUser, $admin, 'plans.view', 'grant'
        );

        return $admin;
    }

    private function limitFeature(string $key = 'gallery_max_photos'): Feature
    {
        return Feature::firstOrCreate(
            ['key' => $key],
            ['name' => 'Jumlah foto galeri', 'type' => 'limit', 'unit' => 'foto']
        );
    }

    private function booleanFeature(string $key = 'whatsapp_button'): Feature
    {
        return Feature::firstOrCreate(
            ['key' => $key],
            ['name' => 'Tombol WhatsApp', 'type' => 'boolean', 'unit' => null]
        );
    }

    /**
     * Pasangan 1 — "sync, bukan merge". Kirim 2 dari 17 key yang
     * sudah terpasang di paket, assert TEPAT 2 baris `plan_features`
     * tersisa untuk paket itu (bukan 17, bukan 19).
     *
     * Sabotase yang WAJIB memerahkan test ini: ubah
     * `PlanConfigurationService::syncFeatures()` dari
     * `$plan->features()->sync($sync)` jadi
     * `$plan->features()->syncWithoutDetaching($sync)` (merge, bukan
     * sync) — baris lama yang tidak dikirim akan tetap ada dan test ini
     * merah.
     */
    public function test_sync_with_partial_payload_removes_rows_not_sent(): void
    {
        $admin = $this->adminWithPlansManage('admin-sync-partial@example.test');

        $plan = Plan::factory()->create();
        $keep1 = $this->limitFeature('gallery_max_photos');
        $keep2 = $this->booleanFeature('whatsapp_button');
        $dropped1 = $this->booleanFeature('full_description');
        $dropped2 = $this->booleanFeature('custom_cover');

        // Paket sudah punya 4 baris plan_features.
        $plan->features()->attach($keep1->id, ['value' => 10, 'enabled' => true]);
        $plan->features()->attach($keep2->id, ['value' => null, 'enabled' => true]);
        $plan->features()->attach($dropped1->id, ['value' => null, 'enabled' => true]);
        $plan->features()->attach($dropped2->id, ['value' => null, 'enabled' => true]);

        $this->assertSame(4, $plan->features()->count());

        // Payload hanya menyebut 2 dari 4 key.
        $this->actingAs($admin)
            ->putJson("/api/admin/plans/{$plan->ulid}/features", [
                'features' => [
                    ['key' => 'gallery_max_photos', 'value' => 10],
                    ['key' => 'whatsapp_button', 'enabled' => true],
                ],
            ])
            ->assertOk();

        $plan->refresh();

        $this->assertSame(2, $plan->features()->count());
        $this->assertTrue($plan->features()->where('key', 'gallery_max_photos')->exists());
        $this->assertTrue($plan->features()->where('key', 'whatsapp_button')->exists());
        $this->assertFalse($plan->features()->where('key', 'full_description')->exists());
        $this->assertFalse($plan->features()->where('key', 'custom_cover')->exists());
    }

    /**
     * Pasangan 2a — `value: null` untuk fitur `limit` DITOLAK 422. Ini
     * bug yang baru ditutup di editor web: mengirim `null` untuk
     * fitur yang sengaja tidak dikonfigurasi harus gagal validasi,
     * BUKAN tersimpan sebagai 0 diam-diam.
     */
    public function test_limit_feature_with_null_value_is_rejected_422(): void
    {
        $admin = $this->adminWithPlansManage('admin-null-limit@example.test');
        $this->limitFeature('max_managers');

        $plan = Plan::factory()->create();

        $this->actingAs($admin)
            ->putJson("/api/admin/plans/{$plan->ulid}/features", [
                'features' => [
                    ['key' => 'max_managers', 'value' => null],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['features.0.value']);

        $this->assertSame(0, $plan->features()->where('key', 'max_managers')->count());
    }

    /**
     * Pasangan 2b (pembanding langsung dari 2a) — `value: 0` untuk
     * fitur `limit` DITERIMA sebagai batas sah ("tidak boleh sama
     * sekali"). `null` dan `0` WAJIB berbeda hasil: menyamakannya
     * (memperlakukan null seolah 0) adalah persis bug yang baru
     * ditutup di frontend (`row.value ?? 0`).
     */
    public function test_limit_feature_with_zero_value_is_accepted_as_a_real_limit(): void
    {
        $admin = $this->adminWithPlansManage('admin-zero-limit@example.test');
        $this->limitFeature('max_managers');

        $plan = Plan::factory()->create();

        $this->actingAs($admin)
            ->putJson("/api/admin/plans/{$plan->ulid}/features", [
                'features' => [
                    ['key' => 'max_managers', 'value' => 0],
                ],
            ])
            ->assertOk();

        $row = $plan->features()->where('key', 'max_managers')->first();

        $this->assertNotNull($row, 'Baris plan_features untuk max_managers wajib tersimpan saat value=0 dikirim eksplisit.');
        $this->assertSame(0, $row->pivot->value);
    }

    /**
     * Pasangan 3 — fitur `boolean` dengan `value` TERKIRIM: `value`
     * harus ditolak (request sudah menegakkan ini di `withValidator`),
     * BUKAN diam-diam tersimpan sebagai angka pada fitur boolean.
     * Pembandingnya: fitur boolean yang sama TANPA `value`, hanya
     * `enabled`, diterima normal.
     */
    public function test_boolean_feature_with_value_sent_is_rejected_but_enabled_only_is_accepted(): void
    {
        $admin = $this->adminWithPlansManage('admin-boolean-value@example.test');
        $this->booleanFeature('whatsapp_button');

        $plan = Plan::factory()->create();

        // Mengirim value pada fitur boolean → 422.
        $this->actingAs($admin)
            ->putJson("/api/admin/plans/{$plan->ulid}/features", [
                'features' => [
                    ['key' => 'whatsapp_button', 'value' => 5, 'enabled' => true],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['features.0.value']);

        $this->assertSame(0, $plan->features()->where('key', 'whatsapp_button')->count());

        // Pembanding: tanpa value, hanya enabled → diterima, value
        // tersimpan NULL (bukan angka apa pun).
        $this->actingAs($admin)
            ->putJson("/api/admin/plans/{$plan->ulid}/features", [
                'features' => [
                    ['key' => 'whatsapp_button', 'enabled' => true],
                ],
            ])
            ->assertOk();

        $row = $plan->features()->where('key', 'whatsapp_button')->first();
        $this->assertNotNull($row);
        $this->assertNull($row->pivot->value);
        $this->assertTrue((bool) $row->pivot->enabled);
    }

    /**
     * Pasangan 4 — key yang TIDAK ADA di tabel `features` DITOLAK,
     * tidak diam-diam dibuat. `exists:features,key` di
     * `SyncPlanFeaturesRequest::rules()` wajib menegakkan ini.
     */
    public function test_unknown_feature_key_is_rejected_not_silently_created(): void
    {
        $admin = $this->adminWithPlansManage('admin-unknown-key@example.test');

        $plan = Plan::factory()->create();

        $this->actingAs($admin)
            ->putJson("/api/admin/plans/{$plan->ulid}/features", [
                'features' => [
                    ['key' => 'fitur_yang_tidak_pernah_ada', 'value' => 10],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['features.0.key']);

        $this->assertFalse(Feature::query()->where('key', 'fitur_yang_tidak_pernah_ada')->exists());
        $this->assertSame(0, $plan->features()->count());
    }

    /**
     * Pasangan 5 — audit log beraktor untuk store/update paket DAN
     * sync fitur (PRD §8.5). Pembanding wajib: DUA admin berbeda
     * melakukan perubahan berbeda, assert log mencatat AKTOR
     * MASING-MASING dengan benar — bukan keduanya tercatat sama (mis.
     * admin terakhir yang login, atau null).
     *
     * Sabotase wajib dicoba terpisah (dilaporkan, tidak diterapkan di
     * sini): kosongkan `PlanConfigurationService` dari pemanggilan
     * `AuditLog::record()` → nol baris di `audit_logs` untuk
     * `plan.created`/`plan.features.synced`, test ini merah.
     */
    public function test_audit_log_records_correct_distinct_actor_for_each_admin(): void
    {
        $adminA = $this->adminWithPlansManage('admin-a@example.test');
        $adminB = $this->adminWithPlansManage('admin-b@example.test');
        $this->limitFeature('gallery_max_photos');

        // Admin A membuat paket.
        $planAResponse = $this->actingAs($adminA)
            ->postJson('/api/admin/plans', [
                'slug' => 'plan-by-admin-a',
                'name' => 'Paket oleh Admin A',
                'price_monthly' => 11000,
            ])
            ->assertCreated();
        $planA = Plan::where('ulid', $planAResponse->json('data.id'))->firstOrFail();

        // Admin B membuat paket LAIN.
        $planBResponse = $this->actingAs($adminB)
            ->postJson('/api/admin/plans', [
                'slug' => 'plan-by-admin-b',
                'name' => 'Paket oleh Admin B',
                'price_monthly' => 22000,
            ])
            ->assertCreated();
        $planB = Plan::where('ulid', $planBResponse->json('data.id'))->firstOrFail();

        // Admin B juga men-sync fitur paket milik Admin A.
        $this->actingAs($adminB)
            ->putJson("/api/admin/plans/{$planA->ulid}/features", [
                'features' => [
                    ['key' => 'gallery_max_photos', 'value' => 5],
                ],
            ])
            ->assertOk();

        $createdLogA = AuditLog::query()
            ->where('action', 'plan.created')
            ->where('subject_id', $planA->id)
            ->first();
        $createdLogB = AuditLog::query()
            ->where('action', 'plan.created')
            ->where('subject_id', $planB->id)
            ->first();
        $syncedLog = AuditLog::query()
            ->where('action', 'plan.features.synced')
            ->where('subject_id', $planA->id)
            ->first();

        $this->assertNotNull($createdLogA);
        $this->assertNotNull($createdLogB);
        $this->assertNotNull($syncedLog);

        // Nol actorId null (CLAUDE.md "audit log beraktor").
        $this->assertNotNull($createdLogA->actor_id);
        $this->assertNotNull($createdLogB->actor_id);
        $this->assertNotNull($syncedLog->actor_id);

        // Aktor masing-masing TEPAT, bukan tertukar atau sama semua.
        $this->assertSame($adminA->id, $createdLogA->actor_id);
        $this->assertSame($adminB->id, $createdLogB->actor_id);
        $this->assertSame($adminB->id, $syncedLog->actor_id);
        $this->assertNotSame($createdLogA->actor_id, $createdLogB->actor_id);
    }
}
