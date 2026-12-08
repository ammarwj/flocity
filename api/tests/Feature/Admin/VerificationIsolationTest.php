<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\EntityVerification;
use App\Models\PlatformRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Invarian "Verified tidak pernah diturunkan dari paket" (PRD §8.4,
 * CLAUDE.md), sisi admin platform:
 *
 *   - Endpoint #6 (`PUT /admin/entities/{ulid}/status`) TIDAK PERNAH
 *     menyentuh `entity_verifications.status`.
 *   - Endpoint #8 (`PUT /admin/verifications/{entityUlid}`) TIDAK
 *     PERNAH menyentuh `entities.status` (publish/unpublish).
 *
 * Dua test berarah berlawanan, bukan satu, supaya kebocoran di kedua
 * arah tertangkap.
 */
class VerificationIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function grantedAdmin(string $permissionSlug): User
    {
        $superRole = PlatformRole::factory()->create(['slug' => 'super_admin']);
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);

        $permissionId = DB::table('permissions')->insertGetId([
            'slug' => $permissionSlug,
            'scope' => 'platform',
            'description' => 'x',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);

        DB::table('user_platform_permissions')->insert([
            'user_id' => $admin->id,
            'permission_id' => $permissionId,
            'effect' => 'grant',
            'granted_by' => User::factory()->create(['platform_role_id' => $superRole->id])->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $admin;
    }

    public function test_changing_entity_status_does_not_change_verification_status(): void
    {
        $admin = $this->grantedAdmin('entities.manage');
        $entity = Entity::factory()->create(['status' => 'published']);
        $verification = EntityVerification::create(['entity_id' => $entity->id, 'status' => 'verified']);

        $this->actingAs($admin)
            ->putJson("/api/admin/entities/{$entity->ulid}/status", ['status' => 'suspended'])
            ->assertOk();

        $this->assertSame('suspended', $entity->fresh()->status);
        $this->assertSame('verified', $verification->fresh()->status, 'Status entitas tidak boleh menurunkan status verifikasi.');
    }

    public function test_deciding_verification_does_not_change_entity_publish_status(): void
    {
        $admin = $this->grantedAdmin('verifications.manage');
        $entity = Entity::factory()->create(['status' => 'published']);
        EntityVerification::create(['entity_id' => $entity->id, 'status' => 'pending']);

        $this->actingAs($admin)
            ->putJson("/api/admin/verifications/{$entity->ulid}", ['decision' => 'rejected'])
            ->assertOk();

        $this->assertSame('rejected', $entity->entityVerification->fresh()->status);
        $this->assertSame('published', $entity->fresh()->status, 'Keputusan verifikasi tidak boleh menyentuh status publish entitas.');
    }

    public function test_approving_verification_is_recorded_in_audit_log_with_correct_actor(): void
    {
        $admin = $this->grantedAdmin('verifications.manage');
        $entity = Entity::factory()->create();
        EntityVerification::create(['entity_id' => $entity->id, 'status' => 'pending']);

        $this->actingAs($admin)
            ->putJson("/api/admin/verifications/{$entity->ulid}", ['decision' => 'verified', 'notes' => 'Dokumen lengkap'])
            ->assertOk();

        $log = AuditLog::where('action', 'verification.decided')->first();

        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->actor_id, 'actor_id wajib tercatat benar, bukan cuma ada.');
        $this->assertSame('pending', $log->changes['from']);
        $this->assertSame('verified', $log->changes['to']);
    }
}
