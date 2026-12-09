<?php

namespace Tests\Feature\Admin;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\PlatformRole;
use App\Models\User;
use App\Services\PermissionOverrideService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Dua sumbu tidak boleh tercampur di gerbang `/api/admin/*`.
 *
 *   - Pengelola ENTITAS (entity_role, platform_role_id NULL) → 401/403
 *     di endpoint admin apa pun, diuji di DUA endpoint berbeda supaya
 *     bukan kebetulan satu controller.
 *   - User biasa (tanpa platform_role, tanpa entity_role) → 403.
 *   - Admin platform TANPA izin tambahan vs DIBERI izin pada endpoint
 *     yang SAMA → hasil beda (403 vs sukses). Ini pasangan yang
 *     membuktikan `platform.staff` middleware tidak sendirian menjawab
 *     "boleh", hanya menyaring "staf atau bukan".
 */
class AdminPlatformAccessTest extends TestCase
{
    use RefreshDatabase;

    private function platformRole(string $slug): PlatformRole
    {
        return PlatformRole::factory()->create(['slug' => $slug]);
    }

    public function test_entity_manager_without_platform_role_is_rejected_on_two_different_admin_endpoints(): void
    {
        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        $entityManager = User::factory()->create(['platform_role_id' => null]);
        EntityMember::create([
            'entity_id' => Entity::factory()->create()->id,
            'user_id' => $entityManager->id,
            'entity_role_id' => $ownerRole->id,
            'accepted_at' => now(),
        ]);

        $this->actingAs($entityManager)->getJson('/api/admin/users')->assertForbidden();
        $this->actingAs($entityManager)->getJson('/api/admin/entities')->assertForbidden();
    }

    public function test_plain_user_without_any_role_is_rejected_on_admin_endpoints(): void
    {
        $plain = User::factory()->create(['platform_role_id' => null]);

        $this->actingAs($plain)->getJson('/api/admin/users')->assertForbidden();
        $this->actingAs($plain)->getJson('/api/admin/audit-logs')->assertForbidden();
    }

    public function test_request_without_token_is_unauthorized_not_forbidden(): void
    {
        $this->getJson('/api/admin/users')->assertUnauthorized();
    }

    /**
     * Yang diuji di sini adalah **middleware**-nya, bukan Policy di
     * belakangnya.
     *
     * Dua test di atas meng-assert status 403 saja — dan Policy juga
     * menjawab 403 untuk orang yang sama, jadi keduanya tetap hijau walau
     * `EnsurePlatformStaff` dikosongkan total. Itu dibuktikan 2026-12-09:
     * middleware diganti `return $next($request)` murni, 117 test tetap
     * lulus. Gerbang pertama seluruh `/api/admin/*` bisa hilang di
     * refactor tanpa satu lampu merah.
     *
     * Pembedanya adalah **pesan**. Middleware menolak dengan kalimatnya
     * sendiri; Policy menolak dengan pesan generik "Anda tidak berhak
     * melakukan tindakan ini." (bootstrap/app.php). Meng-assert kalimat
     * middleware berarti test ini hanya bisa hijau kalau middleware-nya
     * yang menjawab lebih dulu.
     */
    public function test_platform_staff_middleware_itself_rejects_before_any_policy_runs(): void
    {
        $outsider = User::factory()->create(['platform_role_id' => null]);

        $this->actingAs($outsider)
            ->getJson('/api/admin/users')
            ->assertForbidden()
            ->assertJsonPath('message', 'Hanya staf platform yang dapat mengakses area ini.');

        // Endpoint tulis juga, supaya bukan kebetulan satu controller yang
        // kebetulan tidak punya Policy di jalur GET-nya.
        $entity = Entity::factory()->create(['status' => 'published']);

        $this->actingAs($outsider)
            ->putJson("/api/admin/entities/{$entity->ulid}/status", ['status' => 'suspended'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Hanya staf platform yang dapat mengakses area ini.');
    }

    /**
     * Admin dengan lantai sempit (hanya users.view, entities.view,
     * audit_logs.view dari seeder) vs admin yang diberi `entities.manage`
     * lewat override — endpoint SAMA (`PUT /admin/entities/{ulid}/status`).
     */
    public function test_admin_without_grant_is_denied_but_admin_with_grant_succeeds_on_same_endpoint(): void
    {
        $adminRole = $this->platformRole('admin');
        $superRole = $this->platformRole('super_admin');

        DB::table('permissions')->insert([
            'slug' => 'entities.manage',
            'scope' => 'platform',
            'description' => 'x',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $plainAdmin = User::factory()->create(['platform_role_id' => $adminRole->id]);
        $grantedAdmin = User::factory()->create(['platform_role_id' => $adminRole->id]);
        $super = User::factory()->create(['platform_role_id' => $superRole->id]);

        app(PermissionOverrideService::class)->setPlatformPermission(
            $super, $grantedAdmin, 'entities.manage', 'grant'
        );

        $entity = Entity::factory()->create(['status' => 'published']);

        $this->actingAs($plainAdmin)
            ->putJson("/api/admin/entities/{$entity->ulid}/status", ['status' => 'suspended'])
            ->assertForbidden();

        $this->actingAs($grantedAdmin)
            ->putJson("/api/admin/entities/{$entity->ulid}/status", ['status' => 'suspended'])
            ->assertOk();
    }
}
