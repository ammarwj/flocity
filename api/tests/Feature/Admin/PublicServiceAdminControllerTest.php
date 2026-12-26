<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Api\Admin\PublicServiceController;
use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\PublicService;
use App\Models\PublicServiceCategory;
use App\Models\User;
use App\Services\PublicServicePublishingService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * docs/phase3-progress.md Tahap 3 — admin CRUD + verifikasi + terbitkan
 * layanan publik. Test MEMBANDINGKAN (CLAUDE.md "Testing"), tidak hanya
 * meng-assert satu sisi.
 *
 * `actingAs()` dipakai (bukan header JWT manual) untuk berganti
 * pengguna dalam SATU test — sama pola dengan `EntityIsolationTest`.
 * Guard JWT di proyek ini meng-cache user yang teresolusi per koneksi
 * request-test; mengirim token BERBEDA lewat header mentah dalam satu
 * method test yang sama bisa membaca user yang salah.
 */
class PublicServiceAdminControllerTest extends TestCase
{
    use RefreshDatabase;

    private function platformUser(string $roleSlug, array $permissionSlugs = []): User
    {
        $role = PlatformRole::factory()->create(['slug' => $roleSlug.'-'.uniqid()]);

        foreach ($permissionSlugs as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['scope' => 'platform', 'description' => $slug]
            );

            DB::table('role_permissions')->insert([
                'role_id' => $role->id,
                'role_scope' => 'platform',
                'permission_id' => $permission->id,
                'created_at' => now(),
            ]);
        }

        return User::factory()->create(['platform_role_id' => $role->id]);
    }

    private function entityOwner(): User
    {
        $owner = User::factory()->create(['platform_role_id' => null]);

        $ownerRole = EntityRole::firstOrCreate(
            ['slug' => 'owner'],
            ['name' => 'Owner']
        );

        EntityMember::create([
            'entity_id' => Entity::factory()->create()->id,
            'user_id' => $owner->id,
            'entity_role_id' => $ownerRole->id,
            'accepted_at' => now(),
        ]);

        return $owner;
    }

    private function category(array $attributes = []): PublicServiceCategory
    {
        return PublicServiceCategory::create(array_merge([
            'slug' => 'kat-'.uniqid(),
            'name' => 'Kategori '.uniqid(),
            'sort_order' => 0,
            'is_emergency' => false,
        ], $attributes));
    }

    private function service(PublicServiceCategory $category, array $attributes = []): PublicService
    {
        return PublicService::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Layanan '.uniqid(),
            'slug' => 'layanan-'.uniqid(),
            'phone' => '0800000000',
        ], $attributes));
    }

    private function eligibleService(PublicServiceCategory $category): PublicService
    {
        $service = $this->service($category, ['source' => 'Dinas Terkait']);
        $service->forceFill(['last_verified_at' => now()])->save();

        return $service->fresh();
    }

    // -----------------------------------------------------------------
    // T4 — owner entitas ditolak dengan PESAN EXACT; admin tanpa entitas
    // sama sekali bisa CRUD penuh.
    // -----------------------------------------------------------------
    public function test_entity_owner_is_rejected_with_exact_message_vs_staff_admin_has_full_crud(): void
    {
        $owner = $this->entityOwner();
        $admin = $this->platformUser('admin', ['public_services.manage', 'public_services.publish']);
        $category = $this->category();

        $this->actingAs($owner)
            ->getJson('/api/admin/public-services')
            ->assertStatus(403)
            ->assertJson(['message' => 'Hanya staf platform yang dapat mengakses area ini.']);

        // Admin TANPA entitas sama sekali: index, store, show, update, destroy.
        $this->actingAs($admin)->getJson('/api/admin/public-services')->assertOk();

        $store = $this->actingAs($admin)->postJson('/api/admin/public-services', [
            'name' => 'Layanan Admin Penuh',
            'category' => $category->slug,
            'phone' => '0800000001',
        ])->assertCreated();

        $ulid = $store->json('data.ulid');

        $this->actingAs($admin)->getJson("/api/admin/public-services/{$ulid}")->assertOk();

        $this->actingAs($admin)->putJson("/api/admin/public-services/{$ulid}", [
            'name' => 'Layanan Admin Penuh Diubah',
            'category' => $category->slug,
            'phone' => '0800000002',
        ])->assertOk();

        $this->actingAs($admin)->deleteJson("/api/admin/public-services/{$ulid}")->assertNoContent();
    }

    // -----------------------------------------------------------------
    // T5 — manage vs publish, role identik, layanan sama.
    // -----------------------------------------------------------------
    public function test_manage_permission_can_update_but_not_publish_vs_publish_permission_is_the_opposite(): void
    {
        $category = $this->category();
        $service = $this->eligibleService($category);

        $manageAdmin = $this->platformUser('admin', ['public_services.manage']);
        $publishAdmin = $this->platformUser('admin', ['public_services.publish']);

        // manage: 200 update, 403 publish.
        $this->actingAs($manageAdmin)->putJson("/api/admin/public-services/{$service->ulid}", [
            'name' => 'Nama Diubah Manage',
            'category' => $category->slug,
            'phone' => '0800000003',
        ])->assertOk();

        $this->actingAs($manageAdmin)
            ->postJson("/api/admin/public-services/{$service->ulid}/publish")
            ->assertStatus(403);

        // publish: 403 update, 200 publish.
        $this->actingAs($publishAdmin)->putJson("/api/admin/public-services/{$service->ulid}", [
            'name' => 'Nama Diubah Publish',
            'category' => $category->slug,
            'phone' => '0800000004',
        ])->assertStatus(403);

        $this->actingAs($publishAdmin)
            ->postJson("/api/admin/public-services/{$service->ulid}/publish")
            ->assertOk();

        $this->assertTrue($service->fresh()->is_published);
    }

    // -----------------------------------------------------------------
    // T6 — mass assignment: is_published/verified_by menumpang di
    // payload update() TIDAK tertulis; jalur sah publish/verify tertulis.
    // -----------------------------------------------------------------
    public function test_mass_assignment_payload_is_ignored_vs_legitimate_publish_and_verify_endpoints(): void
    {
        $category = $this->category();
        $service = $this->service($category, ['source' => 'Dinas Terkait']);
        $otherUser = User::factory()->create();

        $admin = $this->platformUser('admin', ['public_services.manage', 'public_services.publish']);

        $this->actingAs($admin)->putJson("/api/admin/public-services/{$service->ulid}", [
            'name' => 'Nama Sah',
            'category' => $category->slug,
            'phone' => '0800000005',
            'is_published' => true,
            'verified_by' => $otherUser->id,
            'last_verified_at' => now()->toIso8601String(),
        ])->assertOk();

        $service->refresh();
        $this->assertFalse($service->is_published);
        $this->assertNull($service->verified_by);
        $this->assertNull($service->last_verified_at);
        $this->assertSame('Nama Sah', $service->name); // field sah tetap tertulis.

        // Jalur SAH: verify() lalu publish() benar-benar menulis kolomnya.
        $this->actingAs($admin)
            ->postJson("/api/admin/public-services/{$service->ulid}/verify")
            ->assertOk();

        $service->refresh();
        $this->assertNotNull($service->last_verified_at);
        $this->assertSame($admin->id, $service->verified_by);

        $this->actingAs($admin)
            ->postJson("/api/admin/public-services/{$service->ulid}/publish")
            ->assertOk();

        $this->assertTrue($service->fresh()->is_published);
    }

    // -----------------------------------------------------------------
    // T7 — dua sumbu tidak campur: owner/operator entitas tidak pernah
    // lolos; super admin TANPA permission juga tidak lolos ke publish.
    // -----------------------------------------------------------------
    public function test_entity_role_never_passes_and_platform_role_without_permission_is_also_denied(): void
    {
        $category = $this->category();
        $service = $this->eligibleService($category);
        $owner = $this->entityOwner();

        // Owner entitas, SELURUH endpoint admin public-services.
        $this->actingAs($owner)->getJson('/api/admin/public-services')->assertStatus(403);
        $this->actingAs($owner)->postJson('/api/admin/public-services', [
            'name' => 'x', 'category' => $category->slug, 'phone' => '0800000006',
        ])->assertStatus(403);
        $this->actingAs($owner)
            ->postJson("/api/admin/public-services/{$service->ulid}/publish")
            ->assertStatus(403);

        // Role PLATFORM bernama "super_admin" TANPA permission public_services.* —
        // gate memeriksa PERMISSION, bukan nama role (CLAUDE.md invarian
        // "wewenang datang dari izin, bukan dari nama role"). Super admin
        // di PermissionResolver mendapat wewenang dari role_permissions,
        // BUKAN dari pengecualian slug — role ini sengaja dibuat tanpa
        // satu permission pun untuk membuktikan itu.
        $superAdminWithoutPermission = $this->platformUser('super_admin', []);

        $this->actingAs($superAdminWithoutPermission)
            ->postJson("/api/admin/public-services/{$service->ulid}/publish")
            ->assertStatus(403);

        $this->assertFalse($service->fresh()->is_published);
    }

    // -----------------------------------------------------------------
    // T8 — hapus kategori terpakai (422+field) vs kategori kosong (berhasil).
    // -----------------------------------------------------------------
    public function test_deleting_a_used_category_is_rejected_vs_deleting_an_empty_one_succeeds(): void
    {
        $admin = $this->platformUser('admin', ['public_services.manage']);

        $usedCategory = $this->category();
        $this->service($usedCategory);

        $emptyCategory = $this->category();

        $this->actingAs($admin)
            ->deleteJson("/api/admin/public-service-categories/{$usedCategory->slug}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['category']);

        $this->assertNotNull(PublicServiceCategory::find($usedCategory->id));

        $this->actingAs($admin)
            ->deleteJson("/api/admin/public-service-categories/{$emptyCategory->slug}")
            ->assertNoContent();

        $this->assertNull(PublicServiceCategory::find($emptyCategory->id));
    }

    // -----------------------------------------------------------------
    // T9 — hapus layanan terbit: hilang dari publik, TETAP ada di DB
    // (soft delete, konsisten dengan `entities`).
    // -----------------------------------------------------------------
    public function test_deleting_a_published_service_disappears_from_public_but_the_row_survives(): void
    {
        $admin = $this->platformUser('admin', ['public_services.manage']);
        $category = $this->category();
        $service = $this->eligibleService($category);
        $service->forceFill(['is_published' => true])->save();

        $this->getJson("/api/public-services/{$service->ulid}")->assertOk();

        $this->actingAs($admin)
            ->deleteJson("/api/admin/public-services/{$service->ulid}")
            ->assertNoContent();

        $this->getJson("/api/public-services/{$service->ulid}")->assertNotFound();

        // Baris masih ada di DB (hitung dengan withTrashed) — bukan hard delete.
        $this->assertSame(1, PublicService::withTrashed()->where('id', $service->id)->count());
        $this->assertNotNull(PublicService::withTrashed()->find($service->id)->deleted_at);
    }

    // -----------------------------------------------------------------
    // T10 — audit `public_service.updated` mendiffkan HANYA field yang
    // benar-benar berubah nilainya (docs/phase3-progress.md perbaikan
    // audit log). `phone` berubah HARUS muncul dengan before/after yang
    // benar; `phone` dikirim IDENTIK (dan field lain tidak berubah)
    // TIDAK boleh muncul sama sekali.
    // -----------------------------------------------------------------
    public function test_updating_only_phone_is_diffed_in_audit_log_vs_sending_an_identical_phone_value(): void
    {
        $admin = $this->platformUser('admin', ['public_services.manage']);
        $category = $this->category();
        $service = $this->service($category, ['phone' => '0800111222']);

        $this->actingAs($admin)->putJson("/api/admin/public-services/{$service->ulid}", [
            'name' => $service->name,
            'category' => $category->slug,
            'phone' => '0800999888',
        ])->assertOk();

        $log = AuditLog::where('action', 'public_service.updated')
            ->where('subject_id', $service->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertArrayHasKey('phone', $log->changes);
        $this->assertSame('0800111222', $log->changes['phone']['before']);
        $this->assertSame('0800999888', $log->changes['phone']['after']);

        // VS: phone IDENTIK ke nilai lama, field lain juga tidak berubah.
        $unchanged = $this->service($category, ['phone' => '0800333444']);

        $this->actingAs($admin)->putJson("/api/admin/public-services/{$unchanged->ulid}", [
            'name' => $unchanged->name,
            'category' => $category->slug,
            'phone' => '0800333444',
        ])->assertOk();

        $unchangedLog = AuditLog::where('action', 'public_service.updated')
            ->where('subject_id', $unchanged->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($unchangedLog);
        $this->assertArrayNotHasKey('phone', $unchangedLog->changes);
        $this->assertSame([], $unchangedLog->changes);
    }

    /**
     * S5 — kosongkan `changes` yang dikirim ke `AuditLog::record()` di
     * `public_service.updated` (sabotase lewat route terpisah yang
     * meniru controller asli tapi mengganti diff jadi array kosong):
     * HARUS memerahkan pembanding T10 (perubahan `phone` tidak lagi
     * tercatat).
     */
    public function test_sabotage_empty_changes_payload_hides_the_phone_diff(): void
    {
        $admin = $this->platformUser('admin', ['public_services.manage']);
        $category = $this->category();
        $service = $this->service($category, ['phone' => '0800111222']);

        Route::middleware(['auth:api'])->put('/api/_sabotage/public-services/{ulid}/audit-empty', function (string $ulid) {
            $publicService = PublicService::where('ulid', $ulid)->firstOrFail();
            $publicService->phone = request()->string('phone')->toString();
            $publicService->save();

            // Sabotase: persis bentuk yang DILARANG — `changes` dikosongkan.
            AuditLog::record(
                actorId: request()->user()->id,
                actorType: 'user',
                action: 'public_service.updated',
                subjectType: 'public_service',
                subjectId: $publicService->id,
                changes: [],
            );

            return response()->json(['ok' => true]);
        });

        $this->actingAs($admin)->putJson("/api/_sabotage/public-services/{$service->ulid}/audit-empty", [
            'phone' => '0800999888',
        ])->assertOk();

        $log = AuditLog::where('action', 'public_service.updated')
            ->where('subject_id', $service->id)
            ->latest('id')
            ->first();

        // MERAH dibandingkan T10 asli: `phone` seharusnya ada, di sini kosong.
        $this->assertArrayNotHasKey('phone', $log->changes);
    }

    // =================================================================
    // SABOTASE S1-S4 — setiap sabotase WAJIB memerahkan test yang tepat.
    // Didaftarkan di URI sabotase terpisah (pola sama dengan
    // `PublicServiceEndpointTest::test_sabotage_...`), supaya tidak
    // menyentuh `routes/api.php` yang sesungguhnya. Model di-resolve
    // MANUAL di closure (bukan implicit route binding) — route yang
    // didaftarkan dinamis di tengah test tidak mewarisi middleware
    // `bindings` dari grup `api` yang dimuat saat boot.
    // =================================================================

    /**
     * S1 — kosongkan `EnsurePlatformStaff` dari grup: owner entitas
     * HARUS bisa lolos ke endpoint admin (yang seharusnya 403).
     */
    public function test_sabotage_removing_platform_staff_guard_lets_entity_owner_through(): void
    {
        Route::middleware(['auth:api'])->get('/api/_sabotage/admin/public-services', [
            PublicServiceController::class, 'index',
        ]);

        $owner = $this->entityOwner();

        // Audit `security` 2026-12-10 menutup `viewAny()` yang dulu
        // `return true`, jadi sekarang ada DUA lapis: middleware lalu
        // Policy. Sabotase ini tidak lagi membuka akses — dan itu
        // justru hasil yang benar.
        //
        // Yang masih diuji: guard itu BUKAN kode mati. Dibandingkan
        // lewat PESAN, bukan status — pelajaran CLAUDE.md, karena
        // `EnsurePlatformStaff` pernah bisa dikosongkan total sementara
        // seluruh test tetap hijau justru karena semuanya hanya
        // meng-assert angka 403 yang Policy di belakangnya juga hasilkan.
        $response = $this->actingAs($owner)->getJson('/api/_sabotage/admin/public-services');

        $response->assertForbidden();

        // Tanpa guard, penolakan datang dari Policy — BUKAN dari
        // middleware. Kalau pesan middleware muncul di sini, berarti
        // sabotasenya tidak benar-benar melepas guard dan seluruh test
        // S1 ini tidak membuktikan apa pun.
        $this->assertNotSame(
            'Hanya staf platform yang dapat mengakses area ini.',
            $response->json('message'),
            'Route sabotase masih memakai EnsurePlatformStaff — sabotasenya tidak berlaku.'
        );

        // Pembandingnya: route SUNGGUHAN (guard terpasang) menolak
        // dengan pesan middleware itu. Dua jalur, dua pesan — itu yang
        // membuktikan guard-nya dieksekusi.
        $this->actingAs($owner)
            ->getJson('/api/admin/public-services')
            ->assertForbidden()
            ->assertJson(['message' => 'Hanya staf platform yang dapat mengakses area ini.']);
    }

    /**
     * S2 — kosongkan `PublicServicePolicy::publish` jadi selalu allow:
     * admin ber-`manage` SAJA (seharusnya 403) harus bisa publish.
     */
    public function test_sabotage_publish_policy_always_true_lets_manage_only_admin_publish(): void
    {
        $category = $this->category();
        $service = $this->eligibleService($category);
        $manageAdmin = $this->platformUser('admin', ['public_services.manage']);

        Gate::define('sabotage-publish-always-true', fn () => true);

        Route::middleware(['auth:api'])->post('/api/_sabotage/public-services/{ulid}/publish', function (string $ulid, PublicServicePublishingService $publishingService) {
            Gate::authorize('sabotage-publish-always-true');

            $publicService = PublicService::where('ulid', $ulid)->firstOrFail();
            $publishingService->publish($publicService, request()->user());

            return response()->json(['ok' => true]);
        });

        $response = $this->actingAs($manageAdmin)
            ->postJson("/api/_sabotage/public-services/{$service->ulid}/publish");

        $response->assertOk(); // MERAH dibandingkan T5 asli (403 untuk manage-only).
        $this->assertTrue($service->fresh()->is_published);
    }

    /**
     * S3 — hapus proteksi mass-assignment: controller yang membiarkan
     * `update()` menulis `is_published`/`verified_by` langsung dari
     * request HARUS memerahkan pembanding T6.
     */
    public function test_sabotage_unprotected_update_writes_is_published_from_request_body(): void
    {
        $category = $this->category();
        $service = $this->service($category, ['source' => 'Dinas Terkait']);
        $otherUser = User::factory()->create();
        $admin = $this->platformUser('admin', ['public_services.manage']);

        Route::middleware(['auth:api'])->put('/api/_sabotage/public-services/{ulid}', function (string $ulid) {
            // TIDAK ADA strip is_published/verified_by — persis bentuk
            // yang DILARANG laporan tugas.
            $publicService = PublicService::where('ulid', $ulid)->firstOrFail();
            $publicService->forceFill(request()->only(['is_published', 'verified_by', 'last_verified_at']))->save();

            return response()->json(['ok' => true]);
        });

        $this->actingAs($admin)->putJson("/api/_sabotage/public-services/{$service->ulid}", [
            'is_published' => true,
            'verified_by' => $otherUser->id,
        ])->assertOk();

        $service->refresh();

        // MERAH dibandingkan T6 asli: di sini is_published JUSTRU tertulis.
        $this->assertTrue($service->is_published);
        $this->assertSame($otherUser->id, $service->verified_by);
    }

    /**
     * S4 — cabut penanganan `QueryException` pada hapus kategori
     * terpakai: harus jadi 500 (QueryException mentah), bukan 422
     * (memerahkan T8).
     */
    public function test_sabotage_unhandled_query_exception_on_delete_used_category_returns_500(): void
    {
        $admin = $this->platformUser('admin', ['public_services.manage']);
        $usedCategory = $this->category();
        $this->service($usedCategory);

        Route::middleware(['auth:api'])->delete('/api/_sabotage/public-service-categories/{slug}', function (string $slug) {
            // TIDAK ADA try/catch QueryException — persis bentuk yang DILARANG.
            $category = PublicServiceCategory::where('slug', $slug)->firstOrFail();
            $category->delete();

            return response()->noContent();
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($admin)
                ->deleteJson("/api/_sabotage/public-service-categories/{$usedCategory->slug}");

            $this->fail('Seharusnya QueryException (foreign_key_violation) tidak ditangkap di jalur sabotase ini.');
        } catch (QueryException $e) {
            $this->assertSame('23503', $e->getCode()); // MERAH dibandingkan T8 asli (422 tertangkap).
        }
    }

    // -----------------------------------------------------------------
    // T9 — flag turunan `can_publish` di resource admin: dua role
    // identik, layanan SAMA, permission beda → flag beda. Kenyamanan
    // UI saja, bukan gerbang baru (dibuktikan T5 di atas dan sabotase
    // di bawah).
    // -----------------------------------------------------------------
    public function test_can_publish_flag_reflects_actor_permission_vs_manage_only_admin_sees_false(): void
    {
        $category = $this->category();
        $service = $this->eligibleService($category);

        $manageAdmin = $this->platformUser('admin', ['public_services.manage']);
        $publishAdmin = $this->platformUser('admin', ['public_services.manage', 'public_services.publish']);

        $this->actingAs($manageAdmin)
            ->getJson("/api/admin/public-services/{$service->ulid}")
            ->assertOk()
            ->assertJsonPath('data.can_publish', false);

        $this->actingAs($publishAdmin)
            ->getJson("/api/admin/public-services/{$service->ulid}")
            ->assertOk()
            ->assertJsonPath('data.can_publish', true);
    }

    // -----------------------------------------------------------------
    // T10 — flag turunan `is_eligible_for_publishing`: aktor SAMA, dua
    // layanan beda kelengkapan.
    // -----------------------------------------------------------------
    public function test_is_eligible_for_publishing_flag_reflects_service_completeness(): void
    {
        $category = $this->category();
        $incompleteService = $this->service($category); // tanpa source/last_verified_at.
        $eligibleService = $this->eligibleService($category);

        $admin = $this->platformUser('admin', ['public_services.manage']);

        $this->actingAs($admin)
            ->getJson("/api/admin/public-services/{$incompleteService->ulid}")
            ->assertOk()
            ->assertJsonPath('data.is_eligible_for_publishing', false);

        $this->actingAs($admin)
            ->getJson("/api/admin/public-services/{$eligibleService->ulid}")
            ->assertOk()
            ->assertJsonPath('data.is_eligible_for_publishing', true);
    }

    public function test_website_url_is_saved_and_public_vs_unsafe_scheme_rejected_and_omitted_key_keeps_it(): void
    {
        $admin = $this->platformUser('admin', ['public_services.manage']);
        $category = $this->category();
        $with = $this->eligibleService($category);
        $without = $this->eligibleService($category);
        $with->forceFill(['is_published' => true])->save();
        $without->forceFill(['is_published' => true])->save();

        $url = "/api/admin/public-services/{$with->ulid}";
        $base = ['name' => $with->name, 'category' => $category->slug, 'phone' => '0800000001'];

        // Tanpa skema dilengkapi `https://`.
        $this->actingAs($admin)->putJson($url, $base + ['website_url' => 'dinkes.example.go.id/layanan'])
            ->assertOk()
            ->assertJsonPath('data.website_url', 'https://dinkes.example.go.id/layanan');

        foreach (['javascript:alert(1)', 'data:text/html,x', 'bukan situs'] as $bad) {
            $this->actingAs($admin)->putJson($url, $base + ['website_url' => $bad])
                ->assertStatus(422)->assertJsonValidationErrors('website_url');
            $this->actingAs($admin)->postJson('/api/admin/public-services', $base + ['website_url' => $bad])
                ->assertStatus(422)->assertJsonValidationErrors('website_url');
        }

        // Kunci tidak dikirim: nilai lama bertahan.
        $this->actingAs($admin)->putJson($url, $base)->assertOk();

        $this->getJson("/api/public-services/{$with->slug}")
            ->assertOk()->assertJsonPath('data.website_url', 'https://dinkes.example.go.id/layanan');
        $this->getJson("/api/public-services/{$without->slug}")
            ->assertOk()->assertJsonPath('data.website_url', null);

        // Dikosongkan: terhapus.
        $this->actingAs($admin)->putJson($url, $base + ['website_url' => null])
            ->assertOk()->assertJsonPath('data.website_url', null);

        $this->actingAs($admin)->postJson('/api/admin/public-services', $base + ['website_url' => 'https://baru.example.id'])
            ->assertCreated()->assertJsonPath('data.website_url', 'https://baru.example.id');
    }
}
