<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 4 Tahap 4 (B) — flag turunan `can_manage_catalog`/
 * `can_manage_articles` di `EntityResource` (dashboard entitas).
 * Sebelum ini frontend men-gate optimis (tombol tampil lalu hilang pas
 * 403), melanggar invarian "klien tidak menyusun ulang aturan server"
 * (CLAUDE.md). PENJAWAB TUNGGAL: `PermissionResolver` lewat
 * `User::hasEntityPermission()` — TIDAK PERNAH nama role. Setiap test
 * di sini adalah PEMBANDING.
 */
class EntityResourceCatalogArticleFlagsTest extends TestCase
{
    use RefreshDatabase;

    private function permission(string $slug): Permission
    {
        return Permission::firstOrCreate(['slug' => $slug], ['scope' => 'entity', 'description' => $slug]);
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

    /**
     * @return array<string, array<int, string>>
     */
    public static function flagProvider(): array
    {
        return [
            'can_manage_catalog' => ['can_manage_catalog', 'entity.catalog.manage'],
            'can_manage_articles' => ['can_manage_articles', 'entity.articles.manage'],
        ];
    }

    /**
     * Dua anggota `operator` ber-role IDENTIK (role TIDAK memberi izin
     * ini di lantainya), satu diberi grant per-anggota, satu tidak —
     * flag JSON wajib beda walau role SAMA.
     */
    #[DataProvider('flagProvider')]
    public function test_flag_differs_between_identical_role_members_based_on_grant(string $flag, string $slug): void
    {
        $entity = Entity::factory()->published()->create();
        $operatorRole = EntityRole::factory()->create(['slug' => 'operator']);
        // operatorRole TIDAK diberi slug ini dari role.

        $granted = $this->member($entity, $operatorRole);
        $plain = $this->member($entity, $operatorRole);

        DB::table('entity_member_permissions')->insert([
            'entity_member_id' => $granted->entityMembershipFor($entity)->id,
            'permission_id' => $this->permission($slug)->id,
            'effect' => 'grant',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $grantedResponse = $this->actingAs($granted, 'api')->getJson("/api/entities/{$entity->ulid}");
        $plainResponse = $this->actingAs($plain, 'api')->getJson("/api/entities/{$entity->ulid}");

        $grantedResponse->assertOk()->assertJsonPath("data.{$flag}", true);
        $plainResponse->assertOk()->assertJsonPath("data.{$flag}", false);
    }

    /**
     * `deny` per-anggota mengalahkan grant dari role — dua anggota
     * ber-role SAMA (role mengizinkan), satu di-`deny`.
     */
    #[DataProvider('flagProvider')]
    public function test_deny_override_forces_flag_false_even_though_the_role_grants_it(string $flag, string $slug): void
    {
        $entity = Entity::factory()->published()->create();
        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $ownerRole->id,
            'role_scope' => 'entity',
            'permission_id' => $this->permission($slug)->id,
            'created_at' => now(),
        ]);

        $denied = $this->member($entity, $ownerRole);
        $allowed = $this->member($entity, $ownerRole);

        DB::table('entity_member_permissions')->insert([
            'entity_member_id' => $denied->entityMembershipFor($entity)->id,
            'permission_id' => $this->permission($slug)->id,
            'effect' => 'deny',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $deniedResponse = $this->actingAs($denied, 'api')->getJson("/api/entities/{$entity->ulid}");
        $allowedResponse = $this->actingAs($allowed, 'api')->getJson("/api/entities/{$entity->ulid}");

        $deniedResponse->assertOk()->assertJsonPath("data.{$flag}", false);
        $allowedResponse->assertOk()->assertJsonPath("data.{$flag}", true);
    }
}
