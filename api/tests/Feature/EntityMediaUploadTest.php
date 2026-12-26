<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Feature;
use App\Models\MediaFile;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\ImageConversionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * CLAUDE.md invarian "gambar masuk sebagai WebP terkompresi" dan
 * "batas 10MB per berkas, ditegakkan server" — upload galeri lewat
 * `POST /api/entities/{ulid}/media`.
 *
 * `Storage::fake('r2')` dipakai di sebagian besar test di sini supaya
 * tidak menyentuh bucket dev nyata tiap jalan; satu test terpisah
 * (lihat laporan tugas) dijalankan manual terhadap R2 nyata untuk
 * membuktikan content-type dan path, TIDAK ikut dalam suite ini.
 */
class EntityMediaUploadTest extends TestCase
{
    use RefreshDatabase;

    private function ownerFor(Entity $entity): User
    {
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);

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

        $user = User::factory()->create();

        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        return $user;
    }

    private function tokenFor(User $user): string
    {
        return JWTAuth::fromUser($user);
    }

    /**
     * Phase 2 Tahap 2: upload galeri sekarang ter-gate
     * `FeatureResolver::limit($entity, 'gallery_max_photos')`. Test di
     * sini menguji konversi WebP dan ukuran berkas, bukan batas paket
     * — beri entitas langganan dengan limit yang cukup supaya upload
     * SAH tidak ikut ditolak 403 oleh gate paket.
     */
    private function givePlanWithGalleryLimit(Entity $entity, int $limit = 10): void
    {
        $feature = Feature::firstOrCreate(
            ['key' => 'gallery_max_photos'],
            ['name' => 'Jumlah foto galeri', 'type' => 'limit', 'unit' => 'foto']
        );

        $plan = Plan::factory()->create();
        $plan->features()->attach($feature->id, ['value' => $limit, 'enabled' => true]);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);
    }

    /**
     * Menghasilkan byte PNG valid dipadatkan sampai mendekati ukuran
     * target (default 9MB) — fixture PROGRAMATIK, bukan file besar di
     * repo. Padding ditempel SETELAH chunk PNG penuh (termasuk IEND),
     * yang diabaikan decoder GD, jadi berkasnya tetap PNG valid yang
     * bisa didekode sekaligus berukuran sesuai target.
     */
    private function fakePngBytes(int $targetBytes): string
    {
        $im = imagecreatetruecolor(50, 50);
        imagefill($im, 0, 0, imagecolorallocate($im, 120, 180, 40));
        ob_start();
        imagepng($im);
        $base = ob_get_clean();
        imagedestroy($im);

        $padding = max(0, $targetBytes - strlen($base));

        return $base.random_bytes($padding);
    }

    public function test_uploaded_png_is_stored_as_smaller_webp_than_the_original(): void
    {
        Storage::fake('r2');

        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);
        $this->givePlanWithGalleryLimit($entity);

        $originalBytes = $this->fakePngBytes(9 * 1024 * 1024);
        $tmp = tempnam(sys_get_temp_dir(), 'png');
        file_put_contents($tmp, $originalBytes);
        $file = new UploadedFile($tmp, 'foto.png', 'image/png', null, true);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($owner))
            ->postJson("/api/entities/{$entity->ulid}/media", ['file' => $file])
            ->assertCreated()
            ->assertJsonStructure(['data' => ['id', 'url', 'mime', 'width', 'height']]);

        $this->assertSame('image/webp', $response->json('data.mime'));

        $storedPath = MediaFile::first()->path;

        Storage::disk('r2')->assertExists($storedPath);

        $storedBytes = Storage::disk('r2')->get($storedPath);

        // PEMBANDING: ukuran tersimpan vs ukuran asli, bukan hanya
        // "upload sukses". Kalau konversi tidak jalan, byte yang
        // tersimpan akan IDENTIK dengan PNG 9MB asli.
        $this->assertLessThan(strlen($originalBytes), strlen($storedBytes));
        $this->assertNotSame($originalBytes, $storedBytes);

        // Verifikasi lewat isi berkas (magic byte), bukan ekstensi.
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $this->assertSame('image/webp', finfo_buffer($finfo, $storedBytes));
    }

    /**
     * Pembanding: foto besar vs kecil di slot yang sama, dan foto besar yang
     * SAMA di slot berbeda. Batasnya diubah lewat config supaya angka yang
     * di-hardcode di kode tidak lolos.
     */
    public function test_large_images_are_scaled_down_per_slot_and_small_ones_are_not_enlarged(): void
    {
        Storage::fake('r2');
        config(['media.max_edge.logo' => 300, 'media.max_edge.gallery' => 900]);

        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);
        $this->givePlanWithGalleryLimit($entity);

        $upload = function (string $collection, int $width, int $height) use ($entity, $owner): array {
            $data = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($owner))
                ->postJson("/api/entities/{$entity->ulid}/media", [
                    'file' => UploadedFile::fake()->image('foto.png', $width, $height),
                    'collection' => $collection,
                ])
                ->assertCreated()
                ->json('data');

            // Ukuran dari BYTE yang tersimpan, bukan hanya dari kolomnya.
            $bytes = Storage::disk('r2')->get(MediaFile::latest('id')->first()->path);
            [$storedWidth, $storedHeight] = getimagesizefromstring($bytes);
            $this->assertSame([$data['width'], $data['height']], [$storedWidth, $storedHeight]);

            return [$storedWidth, $storedHeight];
        };

        $this->assertSame([900, 600], $upload('gallery', 1800, 1200));
        $this->assertSame([600, 900], $upload('gallery', 1200, 1800));
        $this->assertSame([200, 100], $upload('gallery', 200, 100));
        $this->assertSame([300, 200], $upload('logo', 1800, 1200));
    }

    public function test_unknown_slot_is_refused_instead_of_stored_at_full_size(): void
    {
        // Pembanding: setiap slot yang dipakai pemanggil punya batasnya.
        foreach (['logo', 'cover', 'gallery', 'catalog', 'article', 'ad'] as $slot) {
            $this->assertSame(10, app(ImageConversionService::class)
                ->convertForSlot(UploadedFile::fake()->image('a.png', 10, 10), $slot)['width']);
        }

        $this->expectException(\InvalidArgumentException::class);

        app(ImageConversionService::class)->convertForSlot(UploadedFile::fake()->image('a.png', 10, 10), 'slot-baru');
    }

    public function test_file_larger_than_10mb_is_rejected_with_422(): void
    {
        Storage::fake('r2');

        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $tooLarge = $this->fakePngBytes(11 * 1024 * 1024);
        $tmp = tempnam(sys_get_temp_dir(), 'png');
        file_put_contents($tmp, $tooLarge);
        $file = new UploadedFile($tmp, 'besar.png', 'image/png', null, true);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($owner))
            ->postJson("/api/entities/{$entity->ulid}/media", ['file' => $file]);

        $response->assertStatus(422)->assertJsonValidationErrors('file');

        // PEMBANDING: tidak ada baris media_files yang tercatat sama
        // sekali — penolakan terjadi SEBELUM konversi/penyimpanan.
        $this->assertSame(0, MediaFile::count());
    }

    public function test_text_file_renamed_with_image_extension_is_rejected(): void
    {
        Storage::fake('r2');

        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $tmp = tempnam(sys_get_temp_dir(), 'txt');
        file_put_contents($tmp, str_repeat('ini bukan gambar sama sekali. ', 100));
        $file = new UploadedFile($tmp, 'foto.webp', 'image/webp', null, true);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($owner))
            ->postJson("/api/entities/{$entity->ulid}/media", ['file' => $file])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertSame(0, MediaFile::count());
    }

    public function test_svg_upload_is_rejected(): void
    {
        Storage::fake('r2');

        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $tmp = tempnam(sys_get_temp_dir(), 'svg');
        file_put_contents($tmp, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $file = new UploadedFile($tmp, 'logo.svg', 'image/svg+xml', null, true);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($owner))
            ->postJson("/api/entities/{$entity->ulid}/media", ['file' => $file])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertSame(0, MediaFile::count());
    }

    /**
     * SVG disamarkan dengan ekstensi `.png` — membuktikan penolakan
     * berbasis ISI berkas (magic byte), bukan ekstensi nama file.
     */
    public function test_svg_disguised_as_png_extension_is_still_rejected(): void
    {
        Storage::fake('r2');

        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $tmp = tempnam(sys_get_temp_dir(), 'svg');
        file_put_contents($tmp, '<svg xmlns="http://www.w3.org/2000/svg"><circle r="5"/></svg>');
        $file = new UploadedFile($tmp, 'logo.png', 'image/png', null, true);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($owner))
            ->postJson("/api/entities/{$entity->ulid}/media", ['file' => $file])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');
    }
}
