<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\PublicServiceReportController;
use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\PublicService;
use App\Models\PublicServiceCategory;
use App\Models\PublicServiceReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * docs/phase3-progress.md Tahap 6 — "Laporan warga nomor ini salah".
 * Test MEMBANDINGKAN (CLAUDE.md "Testing"), tidak hanya meng-assert
 * satu sisi.
 */
class PublicServiceReportEndpointTest extends TestCase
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

    private function publishedService(array $attributes = []): PublicService
    {
        $category = PublicServiceCategory::create([
            'slug' => 'kat-'.uniqid(),
            'name' => 'Kategori '.uniqid(),
            'sort_order' => 0,
        ]);

        $service = PublicService::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Layanan '.uniqid(),
            'slug' => 'layanan-'.uniqid(),
            'phone' => '0800000000',
            'source' => 'Dinas Terkait',
        ], $attributes));

        $service->forceFill(['last_verified_at' => now(), 'is_published' => true])->save();

        return $service->fresh();
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'issue_type' => 'nomor_tidak_aktif',
            'message' => 'Nomor ini sudah tidak bisa dihubungi sejak minggu lalu.',
            'reporter_name' => 'Warga',
            'reporter_contact' => '0811000000',
        ], $overrides);
    }

    // -----------------------------------------------------------------
    // 1 — laporan masuk vs layanan tidak berubah. Diulang untuk jalur
    // handle(resolved).
    // -----------------------------------------------------------------
    public function test_submitting_and_handling_a_report_never_changes_the_public_service(): void
    {
        $service = $this->publishedService();
        $before = $service->toArray();

        $this->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload())
            ->assertCreated();

        $this->assertSame($before, $service->fresh()->toArray());

        $report = PublicServiceReport::where('public_service_id', $service->id)->first();
        $admin = $this->platformUser('admin', ['public_services.manage']);

        $this->actingAs($admin)
            ->postJson("/api/admin/public-service-reports/{$report->ulid}/handle", ['status' => 'resolved'])
            ->assertOk();

        $this->assertSame($before, $service->fresh()->toArray());
        $this->assertSame('resolved', $report->fresh()->status);
    }

    // -----------------------------------------------------------------
    // 2 — empat subjek pada GET /api/admin/public-service-reports.
    // -----------------------------------------------------------------
    public function test_four_subjects_on_admin_report_listing(): void
    {
        $service = $this->publishedService();
        $this->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload())->assertCreated();

        // Anonim tanpa token.
        $this->getJson('/api/admin/public-service-reports')->assertStatus(401);

        // User biasa (role platform NULL).
        $owner = $this->entityOwner();
        $this->actingAs($owner)
            ->getJson('/api/admin/public-service-reports')
            ->assertStatus(403)
            ->assertJson(['message' => 'Hanya staf platform yang dapat mengakses area ini.']);

        // Admin TANPA public_services.manage.
        $adminNoPermission = $this->platformUser('admin', []);
        $this->actingAs($adminNoPermission)
            ->getJson('/api/admin/public-service-reports')
            ->assertStatus(403);

        // Admin DENGAN public_services.manage.
        $adminWithPermission = $this->platformUser('admin', ['public_services.manage']);
        $this->actingAs($adminWithPermission)
            ->getJson('/api/admin/public-service-reports')
            ->assertOk();
    }

    // -----------------------------------------------------------------
    // 3 — anonim bisa kirim, tidak bisa membaca; respons tanpa ulid.
    // -----------------------------------------------------------------
    public function test_anonymous_can_submit_but_response_has_no_report_ulid_and_no_public_read_route_exists(): void
    {
        $service = $this->publishedService();

        $response = $this->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload())
            ->assertCreated();

        $response->assertJsonMissingPath('ulid');
        $response->assertJsonMissingPath('data.ulid');

        $routes = app('router')->getRoutes();
        $publicReadRoutes = [];

        foreach ($routes as $route) {
            if (in_array('GET', $route->methods(), true)
                && str_contains($route->uri(), 'public-service')
                && str_contains($route->uri(), 'report')
                && ! str_starts_with($route->uri(), 'api/admin')) {
                $publicReadRoutes[] = $route->uri();
            }
        }

        $this->assertSame(
            [],
            $publicReadRoutes,
            'Ada route GET publik yang menyentuh laporan: '.implode(', ', $publicReadRoutes)
        );
    }

    // -----------------------------------------------------------------
    // 4 — rate limit per klien, BUKAN global.
    // -----------------------------------------------------------------
    public function test_rate_limit_is_per_client_not_global(): void
    {
        $service = $this->publishedService();

        $clientOne = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10']);

        for ($i = 1; $i <= 3; $i++) {
            $clientOne->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload())
                ->assertCreated();
        }

        $clientOne->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload())
            ->assertStatus(429);

        // Pembanding: klien KEDUA, IP berbeda, tetap 201 meski klien
        // pertama sudah kena limit.
        $clientTwo = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20']);

        $clientTwo->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload())
            ->assertCreated();
    }

    // -----------------------------------------------------------------
    // 5 — batas panjang message: 1001 → 422, 1000 → 201, array → 422.
    // -----------------------------------------------------------------
    public function test_message_length_boundary_and_wrong_type_is_rejected_not_truncated(): void
    {
        $service = $this->publishedService();

        $this->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload([
            'message' => str_repeat('a', 1001),
        ]))->assertStatus(422)->assertJsonValidationErrors(['message']);

        $this->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload([
            'message' => str_repeat('a', 1000),
        ]))->assertCreated();

        $this->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload([
            'message' => ['ini' => 'array, bukan string'],
        ]))->assertStatus(422)->assertJsonValidationErrors(['message']);
    }

    // -----------------------------------------------------------------
    // 6 — issue_type daftar tertutup.
    // -----------------------------------------------------------------
    public function test_issue_type_outside_closed_list_is_rejected_vs_valid_value_is_accepted(): void
    {
        $service = $this->publishedService();

        $this->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload([
            'issue_type' => 'alasan_bebas_bukan_daftar',
        ]))->assertStatus(422)->assertJsonValidationErrors(['issue_type']);

        $this->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload([
            'issue_type' => 'alamat_salah',
        ]))->assertCreated();
    }

    // -----------------------------------------------------------------
    // 7 — kebocoran: field pribadi/internal tidak muncul di response
    // publik layanan (index & show).
    // -----------------------------------------------------------------
    public function test_report_fields_never_leak_into_public_service_responses(): void
    {
        $service = $this->publishedService();
        $this->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload())
            ->assertCreated();

        $leakFields = ['reporter_name', 'reporter_contact', 'message', 'ip_hash', 'admin_note'];

        $show = $this->getJson("/api/public-services/{$service->slug}")->assertOk();
        $showBody = $show->getContent();

        foreach ($leakFields as $field) {
            $this->assertStringNotContainsString($field, $showBody, "Field {$field} bocor di GET show layanan.");
        }

        $index = $this->getJson('/api/public-services')->assertOk();
        $indexBody = $index->getContent();

        foreach ($leakFields as $field) {
            $this->assertStringNotContainsString($field, $indexBody, "Field {$field} bocor di GET index layanan.");
        }
    }

    // -----------------------------------------------------------------
    // 8 — audit log beraktor saat handle().
    // -----------------------------------------------------------------
    public function test_handling_a_report_writes_an_audit_log_entry_with_a_real_actor(): void
    {
        $service = $this->publishedService();
        $this->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload())
            ->assertCreated();

        $report = PublicServiceReport::where('public_service_id', $service->id)->first();
        $admin = $this->platformUser('admin', ['public_services.manage']);

        $this->actingAs($admin)
            ->postJson("/api/admin/public-service-reports/{$report->ulid}/handle", [
                'status' => 'rejected',
                'admin_note' => 'Sudah dicek, nomor masih aktif.',
            ])->assertOk();

        $log = AuditLog::where('action', 'public_service_report.rejected')
            ->where('subject_id', $report->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertNotNull($log->actor_id);
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame($service->id, $log->changes['public_service_id']);
    }

    // -----------------------------------------------------------------
    // 9 — handled_by tidak bisa dipalsukan lewat payload.
    // -----------------------------------------------------------------
    public function test_handled_by_in_payload_is_ignored_the_real_actor_is_stored(): void
    {
        $service = $this->publishedService();
        $this->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload())
            ->assertCreated();

        $report = PublicServiceReport::where('public_service_id', $service->id)->first();
        $realAdmin = $this->platformUser('admin', ['public_services.manage']);
        $spoofedUser = User::factory()->create();

        $this->actingAs($realAdmin)
            ->postJson("/api/admin/public-service-reports/{$report->ulid}/handle", [
                'status' => 'resolved',
                'handled_by' => $spoofedUser->id,
            ])->assertOk();

        $report->refresh();

        $this->assertSame($realAdmin->id, $report->handled_by);
        $this->assertNotSame($spoofedUser->id, $report->handled_by);
    }

    // =================================================================
    // SABOTASE — pola sabotase lewat route sementara, tidak menyentuh
    // berkas sungguhan untuk kasus yang bisa disimulasikan lewat route.
    // =================================================================

    /**
     * S2 (manual, lihat laporan) — dijalankan di sini sebagai pembanding
     * TAMBAHAN lewat route sementara yang meniru Policy kosong: admin
     * TANPA permission tetap bisa mengakses index.
     */
    public function test_sabotage_bypassing_the_policy_lets_admin_without_permission_through(): void
    {
        Route::middleware(['auth:api'])->get('/api/_sabotage/public-service-reports', function () {
            // TIDAK ADA $this->authorize('viewAny', ...) — persis efek
            // Policy yang dikosongkan (selalu allow).
            return response()->json(['data' => PublicServiceReport::all()]);
        });

        $adminNoPermission = $this->platformUser('admin', []);

        $response = $this->actingAs($adminNoPermission)
            ->getJson('/api/_sabotage/public-service-reports');

        $response->assertOk(); // MERAH dibandingkan test "2" asli (403 untuk admin tanpa permission).
    }

    /**
     * S3 (manual, lihat laporan) — route tanpa throttle: empat request
     * dari klien yang sama harus lolos SEMUA (seharusnya yang keempat 429).
     */
    public function test_sabotage_route_without_throttle_lets_the_fourth_request_through(): void
    {
        $service = $this->publishedService();

        Route::post('/api/_sabotage/public-services/{slug}/reports', [
            PublicServiceReportController::class, 'store',
        ]);

        for ($i = 1; $i <= 4; $i++) {
            $response = $this->postJson("/api/_sabotage/public-services/{$service->slug}/reports", $this->validPayload());
            $response->assertCreated(); // MERAH dibandingkan test "4" asli (request ke-4 harus 429).
        }
    }

    /**
     * S4 (manual, lihat laporan) — handle() yang membaca handled_by
     * dari payload alih-alih auth()->id(): aktor yang tersimpan JUSTRU
     * user yang dipalsukan, bukan yang login.
     */
    public function test_sabotage_reading_handled_by_from_payload_lets_it_be_spoofed(): void
    {
        $service = $this->publishedService();
        $this->postJson("/api/public-services/{$service->slug}/reports", $this->validPayload())
            ->assertCreated();

        $report = PublicServiceReport::where('public_service_id', $service->id)->first();
        $realAdmin = $this->platformUser('admin', ['public_services.manage']);
        $spoofedUser = User::factory()->create();

        Route::middleware(['auth:api'])->post('/api/_sabotage/public-service-reports/{ulid}/handle', function (string $ulid) {
            // TIDAK ADA auth()->id() — persis bentuk yang DILARANG:
            // handled_by dibaca langsung dari request.
            $report = PublicServiceReport::where('ulid', $ulid)->firstOrFail();
            $report->forceFill([
                'status' => request()->input('status'),
                'handled_by' => request()->input('handled_by'),
                'handled_at' => now(),
            ])->save();

            return response()->json(['ok' => true]);
        });

        $this->actingAs($realAdmin)
            ->postJson("/api/_sabotage/public-service-reports/{$report->ulid}/handle", [
                'status' => 'resolved',
                'handled_by' => $spoofedUser->id,
            ])->assertOk();

        $report->refresh();

        // MERAH dibandingkan test "9" asli: di sini aktor yang tersimpan
        // JUSTRU user yang dipalsukan.
        $this->assertSame($spoofedUser->id, $report->handled_by);
    }
}
