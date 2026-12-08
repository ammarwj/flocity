<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMedia;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\MediaFile;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pasangan (b) CLAUDE.md "Model data & kepemilikan" — owner vs operator
 * pada aksi SAMA (hapus media galeri), hasil wajib beda.
 *
 * Sejak keputusan user 2026-12-08 role entitas hanya `owner` dan
 * `operator`; `editor` dihapus dan pembedaan wewenang pindah ke izin
 * per-anggota. Test ini jadi tiga pembanding, bukan satu: operator tanpa
 * izin, operator dengan grant, dan operator dengan deny walau role-nya
 * mengizinkan.
 */
class EntityRoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Permission di-seed ulang per test supaya tidak bergantung pada
     * PermissionSeeder — hanya pada bentuk relasi
     * EntityRole -> role_permissions -> permissions.
     */
    private function permission(string $slug): Permission
    {
        return Permission::firstOrCreate(
            ['slug' => $slug],
            ['scope' => 'entity', 'description' => $slug]
        );
    }

    private function grantToRole(EntityRole $role, string $slug): void
    {
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $this->permission($slug)->id,
            'created_at' => now(),
        ]);
    }

    private function override(EntityMember $member, string $slug, string $effect): void
    {
        DB::table('entity_member_permissions')->insert([
            'entity_member_id' => $member->id,
            'permission_id' => $this->permission($slug)->id,
            'effect' => $effect,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function media(Entity $entity): EntityMedia
    {
        return EntityMedia::create([
            'entity_id' => $entity->id,
            'media_file_id' => MediaFile::create([
                'disk' => 'r2',
                'path' => 'entities/'.uniqid().'.webp',
                'mime' => 'image/webp',
                'size_bytes' => 1024,
                'checksum' => uniqid(),
            ])->id,
            'collection' => 'gallery',
            'sort_order' => 0,
        ]);
    }

    private function member(Entity $entity, EntityRole $role): EntityMember
    {
        return EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => User::factory()->create()->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);
    }

    /**
     * Owner boleh (dari role), operator belum boleh (role-nya tidak
     * punya). Satu subjek saja akan hijau walau gate tidak dieksekusi.
     */
    public function test_owner_can_delete_media_but_operator_without_grant_cannot(): void
    {
        $entity = Entity::factory()->create();
        $media = $this->media($entity);

        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        $operatorRole = EntityRole::factory()->create(['slug' => 'operator']);

        $this->grantToRole($ownerRole, 'entity.gallery.manage');
        // operatorRole sengaja TIDAK diberi — itulah lantai sempitnya.

        $owner = $this->member($entity, $ownerRole)->user;
        $operator = $this->member($entity, $operatorRole)->user;

        $this->assertTrue($owner->can('delete', $media));
        $this->assertFalse($operator->can('delete', $media));
    }

    /**
     * Inti keputusan 2026-12-08: dua operator, role IDENTIK, hasil beda —
     * yang satu diberi izin per-anggota, yang satu tidak. Kalau resolver
     * mengabaikan tabel override, kedua assert jadi false dan test merah.
     */
    public function test_grant_per_member_gives_permission_role_does_not_have(): void
    {
        $entity = Entity::factory()->create();
        $media = $this->media($entity);

        $operatorRole = EntityRole::factory()->create(['slug' => 'operator']);

        $granted = $this->member($entity, $operatorRole);
        $plain = $this->member($entity, $operatorRole);

        $this->override($granted, 'entity.gallery.manage', 'grant');

        $this->assertTrue($granted->user->can('delete', $media));
        $this->assertFalse($plain->user->can('delete', $media));
    }

    /**
     * `deny` mengalahkan role. Tanpa ini, mencabut SATU wewenang dari
     * seorang pengelola butuh role baru — ledakan role yang keputusan
     * 2026-12-08 hapus. Pembandingnya anggota dengan role sama tanpa deny.
     */
    public function test_deny_per_member_overrides_permission_granted_by_role(): void
    {
        $entity = Entity::factory()->create();
        $media = $this->media($entity);

        $operatorRole = EntityRole::factory()->create(['slug' => 'operator']);
        $this->grantToRole($operatorRole, 'entity.gallery.manage');

        $denied = $this->member($entity, $operatorRole);
        $allowed = $this->member($entity, $operatorRole);

        $this->override($denied, 'entity.gallery.manage', 'deny');

        $this->assertFalse($denied->user->can('delete', $media));
        $this->assertTrue($allowed->user->can('delete', $media));
    }

    /**
     * Undangan bukan keanggotaan. Dua anggota dengan role dan izin SAMA,
     * beda hanya `accepted_at` — yang belum menerima tidak punya wewenang
     * apa pun.
     */
    public function test_unaccepted_membership_has_no_permission_even_when_granted(): void
    {
        $entity = Entity::factory()->create();
        $media = $this->media($entity);

        $operatorRole = EntityRole::factory()->create(['slug' => 'operator']);
        $this->grantToRole($operatorRole, 'entity.gallery.manage');

        $accepted = $this->member($entity, $operatorRole);

        $pending = EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => User::factory()->create()->id,
            'entity_role_id' => $operatorRole->id,
            'accepted_at' => null,
        ]);
        $this->override($pending, 'entity.gallery.manage', 'grant');

        $this->assertTrue($accepted->user->can('delete', $media));
        $this->assertFalse($pending->user->can('delete', $media));
    }
}
