<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Feature;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Probe independen atas invarian upload CLAUDE.md, diuji lewat **HTTP
 * nyata dengan melewati klien** — bukan lewat service secara langsung.
 *
 * Alasannya: invariannya berbunyi "batas ditegakkan SERVER; atribut
 * `accept` dan pemeriksaan di klien hanya kenyamanan, bukan gerbang".
 * Test yang memanggil service langsung tidak membuktikan itu — ia
 * melewati seluruh lapis request, dan sebuah gerbang yang hanya ada di
 * JavaScript akan tetap hijau.
 *
 * Ditulis terpisah dari test agent pembuat fiturnya, dan menguji dari
 * sudut penyerang: kirim yang terlalu besar, kirim SVG, kirim berkas
 * yang ekstensinya berbohong, kirim sebagai orang yang tidak berhak.
 */
class UploadLimitBypassProbeTest extends TestCase
{
    use RefreshDatabase;

    private function permission(string $slug): Permission
    {
        return Permission::firstOrCreate(
            ['slug' => $slug],
            ['scope' => 'entity', 'description' => $slug]
        );
    }

    /**
     * @return array{0: User, 1: Entity}
     */
    private function ownerWithEntity(): array
    {
        $role = EntityRole::factory()->create(['slug' => 'owner']);

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $this->permission('entity.gallery.manage')->id,
            'created_at' => now(),
        ]);

        $user = User::factory()->create();

        $category = Category::create([
            'slug' => 'kat-'.Str::random(8),
            'name' => 'Kategori',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $entity = Entity::create([
            'ulid' => (string) Str::ulid(),
            'slug' => 'ent-'.Str::random(8),
            'name' => 'Entitas Probe',
            'primary_category_id' => $category->id,
            'status' => 'draft',
            'created_by' => $user->id,
        ]);

        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        // Phase 2 Tahap 2: upload galeri sekarang ter-gate
        // `FeatureResolver::limit($entity, 'gallery_max_photos')`
        // (EntityMediaController). Probe ini menguji validasi UPLOAD
        // (ukuran, mime, isolasi, izin), bukan batas paket — beri
        // entitas langganan paket dengan limit yang cukup supaya
        // satu-satu upload sah di probe ini tidak ikut ditolak 403
        // oleh gate paket yang bukan subjek pengujiannya.
        $this->givePlanWithGalleryLimit($entity, 10);

        return [$user, $entity];
    }

    /**
     * Beri entitas langganan aktif ber-`gallery_max_photos = $limit`,
     * supaya `FeatureResolver::plan()` (Tahap 2) tidak jatuh ke paket
     * default (yang `gallery_max_photos`-nya 0 di seeder/fallback) saat
     * probe ini mengirim upload yang SAH.
     */
    private function givePlanWithGalleryLimit(Entity $entity, int $limit): void
    {
        $feature = Feature::firstOrCreate(
            ['key' => 'gallery_max_photos'],
            ['name' => 'Jumlah foto galeri', 'type' => 'limit', 'unit' => 'foto']
        );

        $plan = Plan::factory()->create(['slug' => 'probe-'.Str::random(8)]);
        $plan->features()->attach($feature->id, ['value' => $limit, 'enabled' => true]);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);
    }

    /**
     * Berkas 11MB dikirim LANGSUNG ke endpoint, melewati klien. Harus
     * 422, dan tidak boleh ada objek tersimpan.
     *
     * Pembandingnya ada di test berikutnya: berkas 1MB yang sah lolos —
     * jadi 422 di sini bukan karena endpoint-nya rusak seluruhnya.
     */
    public function test_oversized_upload_is_rejected_server_side(): void
    {
        Storage::fake('r2');
        [$owner, $entity] = $this->ownerWithEntity();

        // 11 MB > batas 10 MB.
        $file = UploadedFile::fake()->create('besar.png', 11 * 1024, 'image/png');

        $response = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/media", [
                'file' => $file,
                'collection' => 'gallery',
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('file');

        $this->assertEmpty(
            Storage::disk('r2')->allFiles(),
            'Berkas kebesaran tetap tersimpan di R2 — batas tidak menggerbang penyimpanan.'
        );
    }

    /**
     * Pembanding untuk test di atas: berkas sah ukuran wajar lolos.
     * Tanpa ini, 422 di atas bisa berarti "endpoint selalu menolak".
     */
    public function test_valid_upload_within_limit_succeeds(): void
    {
        Storage::fake('r2');
        [$owner, $entity] = $this->ownerWithEntity();

        $file = UploadedFile::fake()->image('wajar.png', 600, 400);

        $response = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/media", [
                'file' => $file,
                'collection' => 'gallery',
            ]);

        $this->assertContains(
            $response->status(),
            [200, 201],
            'Upload sah ditolak: '.$response->getContent()
        );

        $stored = Storage::disk('r2')->allFiles();
        $this->assertCount(1, $stored, 'Objek tersimpan bukan tepat satu.');
        $this->assertStringEndsWith('.webp', $stored[0], 'Objek tersimpan bukan WebP.');
    }

    /**
     * SVG ditolak. SVG yang dilayani inline adalah XSS tersimpan, dan
     * CLAUDE.md melarang memaksanya jadi raster.
     */
    public function test_svg_upload_is_rejected(): void
    {
        Storage::fake('r2');
        [$owner, $entity] = $this->ownerWithEntity();

        $svg = <<<'SVG'
            <svg xmlns="http://www.w3.org/2000/svg" width="100" height="100">
              <script>alert(1)</script>
              <rect width="100" height="100" fill="red"/>
            </svg>
            SVG;

        $path = tempnam(sys_get_temp_dir(), 'probe').'.svg';
        file_put_contents($path, $svg);

        $response = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/media", [
                'file' => new UploadedFile($path, 'logo.svg', 'image/svg+xml', null, true),
                'collection' => 'gallery',
            ]);

        @unlink($path);

        $response->assertStatus(422);
        $this->assertEmpty(Storage::disk('r2')->allFiles(), 'SVG tersimpan di R2.');
    }

    /**
     * Berkas yang ekstensinya berbohong. Validasi wajib berdasarkan ISI
     * (magic byte), bukan nama — nama berkas datang dari klien dan klien
     * bisa berbohong.
     */
    public function test_file_lying_about_its_extension_is_rejected(): void
    {
        Storage::fake('r2');
        [$owner, $entity] = $this->ownerWithEntity();

        $path = tempnam(sys_get_temp_dir(), 'probe').'.webp';
        file_put_contents($path, '<?php echo "bukan gambar"; ?>');

        $response = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/media", [
                'file' => new UploadedFile($path, 'palsu.webp', 'image/webp', null, true),
                'collection' => 'gallery',
            ]);

        @unlink($path);

        $response->assertStatus(422);
        $this->assertEmpty(
            Storage::disk('r2')->allFiles(),
            'Berkas non-gambar berekstensi .webp tersimpan — validasi memakai nama, bukan isi.'
        );
    }

    /**
     * Isolasi antarentitas pada jalur upload. Akun A mengunggah ke
     * entitas milik B. Pembandingnya: A mengunggah ke entitasnya sendiri
     * (test `test_valid_upload_within_limit_succeeds`).
     */
    public function test_upload_to_someone_elses_entity_is_forbidden(): void
    {
        Storage::fake('r2');
        [, $entityB] = $this->ownerWithEntity();
        $outsider = User::factory()->create();

        $response = $this->actingAs($outsider, 'api')
            ->postJson("/api/entities/{$entityB->ulid}/media", [
                'file' => UploadedFile::fake()->image('nyelonong.png', 400, 300),
                'collection' => 'gallery',
            ]);

        $this->assertContains($response->status(), [403, 404], 'Orang luar bisa mengunggah ke entitas orang lain.');
        $this->assertEmpty(Storage::disk('r2')->allFiles());
    }

    /**
     * Anggota dengan role sama, satu diberi `entity.gallery.manage`
     * lewat izin per-anggota dan satu tidak. Hasil wajib beda — ini
     * keputusan 2026-12-08: wewenang dari izin, bukan nama role.
     */
    public function test_member_permission_decides_upload_not_role_name(): void
    {
        Storage::fake('r2');
        [, $entity] = $this->ownerWithEntity();

        $operatorRole = EntityRole::factory()->create(['slug' => 'operator']);
        // Role `operator` sengaja TIDAK diberi entity.gallery.manage.

        $granted = User::factory()->create();
        $grantedMember = EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $granted->id,
            'entity_role_id' => $operatorRole->id,
            'accepted_at' => now(),
        ]);

        DB::table('entity_member_permissions')->insert([
            'entity_member_id' => $grantedMember->id,
            'permission_id' => $this->permission('entity.gallery.manage')->id,
            'effect' => 'grant',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $plain = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $plain->id,
            'entity_role_id' => $operatorRole->id,
            'accepted_at' => now(),
        ]);

        $allowed = $this->actingAs($granted, 'api')
            ->postJson("/api/entities/{$entity->ulid}/media", [
                'file' => UploadedFile::fake()->image('boleh.png', 400, 300),
                'collection' => 'gallery',
            ]);

        $denied = $this->actingAs($plain, 'api')
            ->postJson("/api/entities/{$entity->ulid}/media", [
                'file' => UploadedFile::fake()->image('tidak.png', 400, 300),
                'collection' => 'gallery',
            ]);

        $this->assertContains($allowed->status(), [200, 201], 'Anggota BERIZIN ditolak: '.$allowed->getContent());
        $this->assertContains($denied->status(), [403, 404], 'Anggota TANPA izin lolos.');
    }
}
