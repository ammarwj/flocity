<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\PlatformRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GET /api/admin/audit-logs dan GET /api/admin/entities — bentuk
 * response tidak membocorkan id BIGINT, dan gate permission-nya
 * berfungsi (pembanding: admin dengan izin `*.view` dari seeder lolos,
 * admin tanpa izin apa pun ditolak).
 */
class AuditLogAndEntityListTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_with_entities_view_sees_list_without_bigint_id(): void
    {
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $permissionId = DB::table('permissions')->insertGetId([
            'slug' => 'entities.view',
            'scope' => 'platform',
            'description' => 'x',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('role_permissions')->insert([
            'role_id' => $adminRole->id,
            'role_scope' => 'platform',
            'permission_id' => $permissionId,
            'created_at' => now(),
        ]);
        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);
        Entity::factory()->create();

        $response = $this->actingAs($admin)->getJson('/api/admin/entities')->assertOk();

        // `id` di response ADALAH identifier publik (ulid), bukan BIGINT
        // auto-increment — docs/api-contract.md §3: "Entitas di API
        // dashboard: ulid". Yang diuji: nilainya bukan angka kecil
        // berurutan seperti primary key.
        $this->assertSame(Entity::first()->ulid, $response->json('data.0.id'));
        $this->assertDoesNotMatchRegularExpression('/^\d+$/', (string) $response->json('data.0.id'));
    }

    public function test_entity_without_verification_row_reads_unverified_not_null(): void
    {
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $permissionId = DB::table('permissions')->insertGetId([
            'slug' => 'entities.view',
            'scope' => 'platform',
            'description' => 'x',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('role_permissions')->insert([
            'role_id' => $adminRole->id,
            'role_scope' => 'platform',
            'permission_id' => $permissionId,
            'created_at' => now(),
        ]);
        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);

        // Pembanding: satu entitas tanpa baris verifikasi, satu yang
        // terverifikasi. Tanpa pembanding, test akan hijau walau field
        // ini selalu membalas konstanta.
        $plain = Entity::factory()->create();
        $verified = Entity::factory()->create();
        DB::table('entity_verifications')->insert([
            'entity_id' => $verified->id,
            'status' => 'verified',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rows = collect($this->actingAs($admin)->getJson('/api/admin/entities')->assertOk()->json('data'))
            ->keyBy('id');

        $this->assertSame('unverified', $rows[$plain->ulid]['verification_status']);
        $this->assertSame('verified', $rows[$verified->ulid]['verification_status']);
    }

    public function test_admin_without_entities_view_is_denied(): void
    {
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);

        // Lantai sempit default seeder TIDAK dipasang (test unit ini
        // tidak menjalankan PermissionSeeder); kita hapus permission
        // entities.view sepenuhnya supaya pasti tidak ada.
        $this->actingAs($admin)->getJson('/api/admin/entities')->assertForbidden();
    }

    public function test_audit_log_listing_requires_permission_and_filters_by_subject_type(): void
    {
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $permissionId = DB::table('permissions')->insertGetId([
            'slug' => 'audit_logs.view',
            'scope' => 'platform',
            'description' => 'x',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('role_permissions')->insert([
            'role_id' => $adminRole->id,
            'role_scope' => 'platform',
            'permission_id' => $permissionId,
            'created_at' => now(),
        ]);
        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);

        AuditLog::record(null, 'system', 'subscription.expired', 'subscription', 1);
        AuditLog::record($admin->id, 'user', 'entity.status.changed', 'entity', 1);

        $response = $this->actingAs($admin)
            ->getJson('/api/admin/audit-logs?subject_type=entity')
            ->assertOk();

        $this->assertCount(1, $response->json('data'));
        $this->assertSame('entity.status.changed', $response->json('data.0.action'));
    }
}
