<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\EntitySlug;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * CLAUDE.md invarian "slug profil stabil; slug lama tetap hidup" (PRD
 * §6.9, §14) — QR Code yang sudah dicetak membawa slug LAMA selamanya.
 * Pembanding: slug LAMA dan slug BARU setelah ganti nama, keduanya
 * wajib membuka profil yang benar (bukan 404).
 */
class EntitySlugStabilityTest extends TestCase
{
    use RefreshDatabase;

    private function ownerFor(Entity $entity): User
    {
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);

        $permission = Permission::firstOrCreate(
            ['slug' => 'entity.profile.manage'],
            ['scope' => 'entity', 'description' => 'Kelola profil']
        );

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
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

    public function test_renaming_entity_archives_old_slug_and_both_old_and_new_slug_open_the_profile(): void
    {
        $entity = Entity::factory()->published()->create(['slug' => 'toko-lama', 'name' => 'Toko Lama']);
        $owner = $this->ownerFor($entity);
        $oldSlug = $entity->slug;

        $this->actingAs($owner)
            ->putJson("/api/entities/{$entity->ulid}", ['name' => 'Toko Baru Sekali'])
            ->assertOk();

        $entity->refresh();
        $newSlug = $entity->slug;

        $this->assertNotSame($oldSlug, $newSlug, 'Nama berubah signifikan wajib memicu slug baru.');

        // Slug LAMA diarsipkan, tidak dihapus.
        $this->assertDatabaseHas('entity_slugs', ['entity_id' => $entity->id, 'slug' => $oldSlug]);

        // Pembanding: slug BARU membuka profil langsung.
        $this->getJson("/api/entities/{$newSlug}/public")
            ->assertOk()
            ->assertJsonPath('data.slug', $newSlug);

        // Pembanding: slug LAMA (QR tercetak) tetap mengarah ke profil yang benar lewat redirect,
        // bukan 404.
        $redirect = $this->getJson("/api/entities/{$oldSlug}/public");
        $redirect->assertRedirect("/api/entities/{$newSlug}/public");
    }

    public function test_old_slug_rows_are_never_deleted_by_this_flow(): void
    {
        $entity = Entity::factory()->create(['slug' => 'abadi-satu', 'name' => 'Abadi Satu']);
        $owner = $this->ownerFor($entity);

        $this->actingAs($owner)->putJson("/api/entities/{$entity->ulid}", ['name' => 'Abadi Dua'])->assertOk();
        $entity->refresh();
        $this->actingAs($owner)->putJson("/api/entities/{$entity->ulid}", ['name' => 'Abadi Tiga'])->assertOk();

        $this->assertSame(2, EntitySlug::where('entity_id', $entity->id)->count(), 'Dua kali ganti nama = dua baris arsip, tidak ada yang terhapus.');
    }
}
