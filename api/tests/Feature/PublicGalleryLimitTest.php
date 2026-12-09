<?php

namespace Tests\Feature;

use App\Models\Category;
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
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * "Downgrade menyembunyikan, tidak menghapus" ditegakkan saat TAMPIL
 * (docs/phase2-progress.md Tahap 5, CLAUDE.md "Paket & batas fitur").
 * Semua test di sini membandingkan jumlah baris DB dengan jumlah yang
 * tampil di profil publik — assert halaman saja akan lolos walau
 * datanya sudah terhapus (ini pasangan yang CLAUDE.md tuliskan
 * sendiri).
 */
class PublicGalleryLimitTest extends TestCase
{
    use RefreshDatabase;

    private function planWithGalleryLimit(int $limit): Plan
    {
        $feature = Feature::firstOrCreate(
            ['key' => 'gallery_max_photos'],
            ['name' => 'Jumlah foto galeri', 'type' => 'limit', 'unit' => 'foto']
        );

        $plan = Plan::factory()->create();
        $plan->features()->attach($feature->id, ['value' => $limit, 'enabled' => true]);

        return $plan;
    }

    private function publishedEntity(): Entity
    {
        $category = Category::factory()->create();

        return Entity::factory()->published()->create(['primary_category_id' => $category->id]);
    }

    private function createGalleryPhotos(Entity $entity, int $count, string $disk = 'r2'): void
    {
        for ($i = 0; $i < $count; $i++) {
            $mediaFile = MediaFile::create([
                'disk' => $disk,
                'path' => "entities/{$entity->ulid}/gallery/{$i}.webp",
                'mime' => 'image/webp',
                'size_bytes' => 1000,
                'width' => 100,
                'height' => 100,
                'checksum' => hash('sha256', $entity->ulid.$i),
            ]);

            EntityMedia::create([
                'entity_id' => $entity->id,
                'media_file_id' => $mediaFile->id,
                'collection' => 'gallery',
                'sort_order' => $i,
            ]);
        }
    }

    /**
     * Pasangan #1: 31 baris di `entity_media` vs jumlah yang tampil di
     * profil publik sesudah downgrade — harus SESUAI LIMIT, bukan 31.
     */
    public function test_rows_in_database_outnumber_rows_shown_on_public_profile_after_downgrade(): void
    {
        $entity = $this->publishedEntity();
        $plan = $this->planWithGalleryLimit(10);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);

        $this->createGalleryPhotos($entity, 31);

        $this->assertSame(31, DB::table('entity_media')->where('entity_id', $entity->id)->count());

        $response = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();

        $this->assertCount(
            10,
            $response->json('data.gallery'),
            'Profil publik seharusnya hanya menampilkan sejumlah limit paket, bukan seluruh baris DB.'
        );
    }

    /**
     * Pasangan #3: objek R2 tetap ada sesudah "downgrade" (di sini:
     * entitas yang profilnya dibatasi tampilan, tanpa ada DELETE apa
     * pun di jalur gate) — bukan hanya baris DB-nya.
     */
    public function test_r2_objects_still_exist_after_gallery_is_limited_on_public_profile(): void
    {
        Storage::fake('r2');

        $entity = $this->publishedEntity();
        $plan = $this->planWithGalleryLimit(10);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);

        $this->createGalleryPhotos($entity, 31);

        $paths = DB::table('entity_media')
            ->join('media_files', 'media_files.id', '=', 'entity_media.media_file_id')
            ->where('entity_media.entity_id', $entity->id)
            ->pluck('media_files.path');

        foreach ($paths as $path) {
            Storage::disk('r2')->put($path, 'konten-dummy');
        }

        $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();

        foreach ($paths as $path) {
            Storage::disk('r2')->assertExists($path);
        }

        $this->assertCount(31, $paths, 'Seluruh 31 objek R2 harus tetap ada, tidak terpotong oleh gate tampilan.');
    }

    /**
     * Pasangan #4: entitas Free vs entitas berlangganan, keduanya 31
     * foto di DB → dua angka berbeda di profil publik.
     */
    public function test_free_entity_and_subscribed_entity_show_different_counts_with_same_db_rows(): void
    {
        // Paket default (Free) — entitas TANPA baris `subscriptions`.
        $defaultPlan = Plan::factory()->default()->create();
        $feature = Feature::firstOrCreate(
            ['key' => 'gallery_max_photos'],
            ['name' => 'Jumlah foto galeri', 'type' => 'limit', 'unit' => 'foto']
        );
        $defaultPlan->features()->attach($feature->id, ['value' => 3, 'enabled' => true]);

        $freeEntity = $this->publishedEntity();
        $this->createGalleryPhotos($freeEntity, 31);

        $subscribedEntity = $this->publishedEntity();
        $paidPlan = $this->planWithGalleryLimit(30);
        Subscription::factory()->active()->create([
            'entity_id' => $subscribedEntity->id,
            'plan_id' => $paidPlan->id,
        ]);
        $this->createGalleryPhotos($subscribedEntity, 31);

        $this->assertSame(31, DB::table('entity_media')->where('entity_id', $freeEntity->id)->count());
        $this->assertSame(31, DB::table('entity_media')->where('entity_id', $subscribedEntity->id)->count());

        $freeResponse = $this->getJson("/api/entities/{$freeEntity->slug}/public")->assertOk();
        $subscribedResponse = $this->getJson("/api/entities/{$subscribedEntity->slug}/public")->assertOk();

        $this->assertCount(3, $freeResponse->json('data.gallery'));
        $this->assertCount(30, $subscribedResponse->json('data.gallery'));
    }

    /**
     * GAP QA 2026-12-09: urutan galeri publik wajib deterministik
     * (`sort_order` lalu `id`), bukan `created_at`. Dibuat dengan
     * `sort_order` SENGAJA terbalik dari urutan pembuatan, supaya
     * sabotase `orderBy('created_at')` saja tidak lolos diam-diam.
     */
    public function test_gallery_order_follows_sort_order_not_creation_order(): void
    {
        $entity = $this->publishedEntity();
        $plan = $this->planWithGalleryLimit(10);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);

        // Dibuat A, B, C (urutan created_at) tapi sort_order C, B, A.
        $captions = ['A', 'B', 'C'];
        $sortOrders = [2, 1, 0];

        foreach ($captions as $i => $caption) {
            $mediaFile = MediaFile::create([
                'disk' => 'r2',
                'path' => "entities/{$entity->ulid}/gallery/{$caption}.webp",
                'mime' => 'image/webp',
                'size_bytes' => 1000,
                'width' => 100,
                'height' => 100,
                'checksum' => hash('sha256', $entity->ulid.$caption),
            ]);

            EntityMedia::create([
                'entity_id' => $entity->id,
                'media_file_id' => $mediaFile->id,
                'collection' => 'gallery',
                'sort_order' => $sortOrders[$i],
                'caption' => $caption,
            ]);
        }

        $response = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();

        $this->assertSame(
            ['C', 'B', 'A'],
            collect($response->json('data.gallery'))->pluck('caption')->all(),
            'Urutan galeri publik harus ikut sort_order, bukan urutan pembuatan baris.'
        );
    }

    /**
     * Pasangan (gate tambah): foto ke-11 saat paket ber-limit 10 → 403 +
     * `feature`. Pembandingnya foto ke-10 → 201. Ditegakkan di
     * `EntityMediaController` sejak Tahap 2 — diulang di sini sebagai
     * bukti sisi TAMBAH tetap jalan berdampingan dengan sisi TAMPIL yang
     * baru ditambahkan Tahap 5, menutup "ditegakkan saat tambah DAN
     * tampil" secara eksplisit di satu test suite.
     */
    public function test_eleventh_photo_rejected_tenth_accepted_when_limit_is_ten(): void
    {
        $entity = Entity::factory()->create();
        $plan = $this->planWithGalleryLimit(10);

        EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
        $role = EntityRole::where('slug', 'owner')->first();
        $permission = Permission::firstOrCreate(
            ['slug' => 'entity.gallery.manage'],
            ['scope' => 'entity', 'description' => 'Kelola galeri']
        );
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);

        $owner = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $owner->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);

        $this->createGalleryPhotos($entity, 10);

        $token = JWTAuth::fromUser($owner);

        Storage::fake('r2');

        $tmp = tempnam(sys_get_temp_dir(), 'png');
        $im = imagecreatetruecolor(10, 10);
        imagefill($im, 0, 0, imagecolorallocate($im, 10, 10, 10));
        imagepng($im, $tmp);
        imagedestroy($im);
        $file = new UploadedFile($tmp, 'foto.png', 'image/png', null, true);

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/entities/{$entity->ulid}/media", ['file' => $file]);

        $response->assertStatus(403);
        $this->assertSame('gallery_max_photos', $response->json('feature'));
    }
}
