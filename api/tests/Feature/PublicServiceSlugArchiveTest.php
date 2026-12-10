<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\PublicService;
use App\Models\PublicServiceCategory;
use App\Models\PublicServiceSlug;
use App\Models\User;
use App\Services\PublicServiceSlugService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Koreksi tech-lead (laporan tugas, docs/phase3-progress.md §0.11):
 * arsip slug layanan publik DIBATALKAN dari "sengaja tidak dibuat"
 * jadi WAJIB ada, pola persis `entity_slugs`. Test di sini
 * MEMBANDINGKAN (CLAUDE.md "Testing") — slug lama vs slug baru, dan
 * generasi pertama vs generasi kedua sesudah dua kali ganti nama.
 */
class PublicServiceSlugArchiveTest extends TestCase
{
    use RefreshDatabase;

    private function adminWithManagePermission(): User
    {
        $role = PlatformRole::factory()->create(['slug' => 'admin-'.uniqid()]);
        $permission = Permission::firstOrCreate(
            ['slug' => 'public_services.manage'],
            ['scope' => 'platform', 'description' => 'Mengelola layanan publik']
        );

        DB::table('role_permissions')->insert([
            'role_id' => $role->id,
            'role_scope' => 'platform',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);

        return User::factory()->create(['platform_role_id' => $role->id]);
    }

    private function authHeader(User $user): array
    {
        return ['Authorization' => 'Bearer '.JWTAuth::fromUser($user)];
    }

    private function category(): PublicServiceCategory
    {
        return PublicServiceCategory::create([
            'slug' => 'kategori-'.uniqid(),
            'name' => 'Kategori Probe',
            'sort_order' => 0,
            'is_emergency' => false,
        ]);
    }

    private function publishedService(PublicServiceCategory $category, string $name): PublicService
    {
        $service = PublicService::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => Str::slug($name).'-'.uniqid(),
            'phone' => '0800000000',
            'source' => 'Dinas Terkait',
        ]);

        $service->forceFill(['last_verified_at' => now(), 'is_published' => true])->save();

        return $service->fresh();
    }

    /**
     * T1 — ganti nama SATU kali: slug lama DAN slug baru dua-duanya
     * membuka layanan yang benar; slug lama membawa `canonical_slug`
     * = slug baru.
     */
    public function test_renaming_once_keeps_both_old_and_new_slug_resolvable(): void
    {
        $admin = $this->adminWithManagePermission();
        $category = $this->category();

        $service = $this->publishedService($category, 'Ambulans Kota Lama');
        $ulid = $service->ulid;
        $oldSlug = $service->slug;

        $this->withHeaders($this->authHeader($admin))->putJson("/api/admin/public-services/{$ulid}", [
            'name' => 'Ambulans Kota Baru',
            'category' => $category->slug,
            'phone' => '119',
            'source' => 'Dinas Kesehatan',
        ])->assertOk();

        $newSlug = PublicService::where('ulid', $ulid)->value('slug');
        $this->assertNotSame($oldSlug, $newSlug);

        $byOldSlug = $this->getJson("/api/public-services/{$oldSlug}")->assertOk();
        $this->assertSame($ulid, $byOldSlug->json('data.ulid'));
        $this->assertSame($newSlug, $byOldSlug->json('data.canonical_slug'));

        $byNewSlug = $this->getJson("/api/public-services/{$newSlug}")->assertOk();
        $this->assertSame($ulid, $byNewSlug->json('data.ulid'));
        $this->assertSame($newSlug, $byNewSlug->json('data.canonical_slug'));
    }

    /**
     * T2 — ganti nama DUA kali: slug generasi PERTAMA (paling lama)
     * tetap membuka layanan yang benar. Pembuktian arsipnya TABEL,
     * bukan kolom tunggal — kolom tunggal akan mematikan generasi
     * pertama begitu generasi kedua ditulis.
     */
    public function test_renaming_twice_keeps_the_first_generation_slug_resolvable(): void
    {
        $admin = $this->adminWithManagePermission();
        $category = $this->category();

        $service = $this->publishedService($category, 'Puskesmas Generasi Satu');
        $ulid = $service->ulid;
        $firstGenerationSlug = $service->slug;

        $this->withHeaders($this->authHeader($admin))->putJson("/api/admin/public-services/{$ulid}", [
            'name' => 'Puskesmas Generasi Dua',
            'category' => $category->slug,
            'phone' => '0800000001',
        ])->assertOk();

        $secondGenerationSlug = PublicService::where('ulid', $ulid)->value('slug');

        $this->withHeaders($this->authHeader($admin))->putJson("/api/admin/public-services/{$ulid}", [
            'name' => 'Puskesmas Generasi Tiga',
            'category' => $category->slug,
            'phone' => '0800000001',
        ])->assertOk();

        $thirdGenerationSlug = PublicService::where('ulid', $ulid)->value('slug');

        $this->assertNotSame($firstGenerationSlug, $secondGenerationSlug);
        $this->assertNotSame($secondGenerationSlug, $thirdGenerationSlug);

        // Generasi PERTAMA, yang paling lama, tetap resolve ke layanan yang benar.
        $byFirstGeneration = $this->getJson("/api/public-services/{$firstGenerationSlug}")->assertOk();
        $this->assertSame($ulid, $byFirstGeneration->json('data.ulid'));
        $this->assertSame($thirdGenerationSlug, $byFirstGeneration->json('data.canonical_slug'));

        // Generasi KEDUA juga masih resolve.
        $bySecondGeneration = $this->getJson("/api/public-services/{$secondGenerationSlug}")->assertOk();
        $this->assertSame($ulid, $bySecondGeneration->json('data.ulid'));

        // Generasi TERKINI.
        $byThirdGeneration = $this->getJson("/api/public-services/{$thirdGenerationSlug}")->assertOk();
        $this->assertSame($ulid, $byThirdGeneration->json('data.ulid'));
        $this->assertSame($thirdGenerationSlug, $byThirdGeneration->json('data.canonical_slug'));
    }

    /**
     * T3 — layanan B TIDAK bisa mengklaim slug yang sudah diarsipkan
     * layanan A. Dua pembanding: (a) B dengan nama yang menghasilkan
     * slug dasar sama persis dengan arsip A → digenerate ulang dengan
     * sufiks, bukan menimpa; (b) slug yang benar-benar bebas →
     * diterima tanpa sufiks.
     */
    public function test_service_b_cannot_hijack_a_slug_already_archived_by_service_a(): void
    {
        $category = $this->category();

        $serviceA = PublicService::create([
            'category_id' => $category->id,
            'name' => 'Nama Lama A',
            'slug' => 'nama-lama-a-'.uniqid(),
            'phone' => '0800000002',
        ]);

        // Arsipkan slug A secara langsung (simulasi A sudah pernah ganti nama).
        $archivedSlug = 'kantor-bersama-'.uniqid();
        PublicServiceSlug::create(['public_service_id' => $serviceA->id, 'slug' => $archivedSlug]);

        $serviceB = PublicService::create([
            'category_id' => $category->id,
            'name' => 'Nama Lain B',
            'slug' => 'nama-lain-b-'.uniqid(),
            'phone' => '0800000003',
        ]);

        $slugService = app(PublicServiceSlugService::class);

        // (a) B mencoba pakai PERSIS slug yang diarsipkan A → ditolak, digenerate ulang dengan sufiks.
        $resolved = $slugService->unique($archivedSlug, $serviceB->id);
        $this->assertNotSame($archivedSlug, $resolved);
        $this->assertStringStartsWith($archivedSlug.'-', $resolved);

        // (b) Pembanding: slug yang benar-benar bebas → diterima mentah, tanpa sufiks.
        $freeSlug = 'benar-benar-bebas-'.uniqid();
        $resolvedFree = $slugService->unique($freeSlug, $serviceB->id);
        $this->assertSame($freeSlug, $resolvedFree);
    }
}
