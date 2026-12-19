<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMedia;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Feature;
use App\Models\MediaFile;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Media tersimpan di dashboard entitas (2026-12-20): galeri, logo, cover.
 * Setiap test membandingkan dua subjek — anggota vs bukan anggota,
 * paket dengan vs tanpa `custom_cover`, logo vs galeri saat diunggah
 * dua kali (CLAUDE.md "Testing").
 */
class DashboardEntityMediaTest extends TestCase
{
    use RefreshDatabase;

    private function plan(bool $customCover, int $galleryMax): Plan
    {
        $plan = Plan::factory()->create(['slug' => 'probe-'.uniqid()]);
        $cover = Feature::firstOrCreate(['key' => 'custom_cover'], ['name' => 'custom_cover', 'type' => 'boolean', 'unit' => null]);
        $gallery = Feature::firstOrCreate(['key' => 'gallery_max_photos'], ['name' => 'gallery_max_photos', 'type' => 'limit', 'unit' => null]);
        $plan->features()->attach($cover->id, ['value' => 0, 'enabled' => $customCover]);
        $plan->features()->attach($gallery->id, ['value' => $galleryMax, 'enabled' => true]);

        return $plan;
    }

    private function ownedEntity(User $owner, bool $customCover = true, int $galleryMax = 30): Entity
    {
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
        $permission = Permission::firstOrCreate(['slug' => 'entity.gallery.manage'], ['scope' => 'entity', 'description' => 'gallery']);
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id, 'role_scope' => 'entity', 'permission_id' => $permission->id, 'created_at' => now(),
        ]);

        $entity = Entity::factory()->published()->create(['created_by' => $owner->id]);
        EntityMember::create([
            'entity_id' => $entity->id, 'user_id' => $owner->id, 'entity_role_id' => $role->id, 'accepted_at' => now(),
        ]);
        Subscription::factory()->active()->create([
            'entity_id' => $entity->id, 'plan_id' => $this->plan($customCover, $galleryMax)->id,
        ]);

        return $entity;
    }

    private function media(Entity $entity, string $collection, int $sortOrder = 0): EntityMedia
    {
        return EntityMedia::create([
            'entity_id' => $entity->id,
            'media_file_id' => MediaFile::create([
                'disk' => 'r2',
                'path' => 'entities/'.$entity->ulid.'/'.$collection.'/'.uniqid().'.webp',
                'mime' => 'image/webp',
                'size_bytes' => 2048,
                'checksum' => uniqid(),
            ])->id,
            'collection' => $collection,
            'sort_order' => $sortOrder,
        ]);
    }

    private function png(): UploadedFile
    {
        $im = imagecreatetruecolor(10, 10);
        imagefill($im, 0, 0, imagecolorallocate($im, 1, 2, 3));
        ob_start();
        imagepng($im);
        $bytes = ob_get_clean();
        imagedestroy($im);
        $tmp = tempnam(sys_get_temp_dir(), 'png');
        file_put_contents($tmp, $bytes);

        return new UploadedFile($tmp, 'foto.png', 'image/png', null, true);
    }

    public function test_member_sees_stored_media_including_hidden_photos_but_another_account_sees_none(): void
    {
        $owner = User::factory()->create();
        $entity = $this->ownedEntity($owner, galleryMax: 2);
        foreach ([1, 2, 3] as $order) {
            $this->media($entity, 'gallery', $order);
        }
        $this->media($entity, 'logo');
        $this->media($entity, 'cover');

        $asOwner = $this->actingAs($owner, 'api')->getJson("/api/entities/{$entity->ulid}")->assertOk();

        // Tiga baris tersimpan; paket hanya menampilkan dua di profil publik.
        $this->assertCount(3, $asOwner->json('data.gallery'));
        $this->assertSame([true, true, false], array_column($asOwner->json('data.gallery'), 'is_public'));
        $this->assertNotNull($asOwner->json('data.logo.url'));
        $this->assertNotNull($asOwner->json('data.cover.url'));

        // Akun login lain boleh membuka entitas published (EntityPolicy::view),
        // tapi tidak boleh melihat foto yang disembunyikan paketnya.
        $stranger = User::factory()->create();
        $asStranger = $this->actingAs($stranger, 'api')->getJson("/api/entities/{$entity->ulid}")->assertOk();

        foreach (['gallery', 'logo', 'cover'] as $key) {
            $this->assertArrayNotHasKey($key, $asStranger->json('data'), "{$key} bocor ke bukan anggota");
        }
    }

    public function test_cover_flag_follows_the_plan_of_each_entity_not_the_account(): void
    {
        $owner = User::factory()->create();
        $withCover = $this->ownedEntity($owner, customCover: true);
        $withoutCover = $this->ownedEntity($owner, customCover: false);

        $this->actingAs($owner, 'api')->getJson("/api/entities/{$withCover->ulid}")
            ->assertJsonPath('data.can_upload_cover', true)
            ->assertJsonPath('data.can_manage_media', true);
        $this->actingAs($owner, 'api')->getJson("/api/entities/{$withoutCover->ulid}")
            ->assertJsonPath('data.can_upload_cover', false)
            ->assertJsonPath('data.can_manage_media', true);
    }

    public function test_new_logo_replaces_the_old_one_while_gallery_uploads_accumulate(): void
    {
        Storage::fake('r2');
        $owner = User::factory()->create();
        $entity = $this->ownedEntity($owner);

        foreach (['logo', 'logo', 'gallery', 'gallery'] as $collection) {
            $this->actingAs($owner, 'api')
                ->postJson("/api/entities/{$entity->ulid}/media", ['collection' => $collection, 'file' => $this->png()])
                ->assertCreated();
        }

        $this->assertSame(1, EntityMedia::where('entity_id', $entity->id)->where('collection', 'logo')->count());
        $this->assertSame(2, EntityMedia::where('entity_id', $entity->id)->where('collection', 'gallery')->count());

        // Objek R2 logo lama ikut dibuang: hanya tiga objek tersisa (1 logo + 2 galeri).
        $this->assertCount(3, Storage::disk('r2')->allFiles());
        $this->assertSame(3, MediaFile::count());
    }
}
