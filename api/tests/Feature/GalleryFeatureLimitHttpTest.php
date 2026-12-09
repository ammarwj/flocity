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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Phase 2 Tahap 2 — tugas qa 2026-12-09, menyusul keputusan user
 * Free = 3 foto (PlanSeeder). Gate batas galeri lewat HTTP NYATA
 * (`POST /api/entities/{ulid}/media`), bukan memanggil
 * `FeatureResolver` langsung — pasangan pembanding wajib
 * `.claude/agents/qa.md` baris "Batas galeri per paket".
 */
class GalleryFeatureLimitHttpTest extends TestCase
{
    use RefreshDatabase;

    private function galleryFeature(): Feature
    {
        return Feature::firstOrCreate(
            ['key' => 'gallery_max_photos'],
            ['name' => 'Jumlah foto galeri', 'type' => 'limit', 'unit' => 'foto']
        );
    }

    private function planWithGalleryLimit(int $limit, bool $default = false): Plan
    {
        $plan = Plan::factory()->create(['is_default' => $default]);
        $plan->features()->attach($this->galleryFeature()->id, ['value' => $limit, 'enabled' => true]);

        return $plan;
    }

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

    private function token(User $user): string
    {
        return JWTAuth::fromUser($user);
    }

    private function tinyPngUploadedFile(string $name = 'foto.png'): UploadedFile
    {
        $im = imagecreatetruecolor(10, 10);
        imagefill($im, 0, 0, imagecolorallocate($im, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        ob_start();
        imagepng($im);
        $bytes = ob_get_clean();
        imagedestroy($im);

        $tmp = tempnam(sys_get_temp_dir(), 'png');
        file_put_contents($tmp, $bytes);

        return new UploadedFile($tmp, $name, 'image/png', null, true);
    }

    private function upload(User $user, Entity $entity): TestResponse
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$this->token($user))
            ->postJson("/api/entities/{$entity->ulid}/media", [
                'file' => $this->tinyPngUploadedFile(),
                'collection' => 'gallery',
            ]);
    }

    /**
     * Entitas Free (limit 3): foto ke-1,2,3 lolos (201), foto ke-4
     * ditolak 403 dengan body `feature = gallery_max_photos` dan
     * `limit = 3`. Lewat HTTP nyata, bukan memanggil resolver
     * langsung — pembanding wajib ada di sini (bukan assert tunggal
     * penolakan).
     */
    public function test_free_entity_third_photo_succeeds_fourth_is_rejected_with_feature_limit_body(): void
    {
        Storage::fake('r2');

        Plan::factory()->default()->create()->features()->attach(
            $this->galleryFeature()->id,
            ['value' => 3, 'enabled' => true]
        );

        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        for ($i = 1; $i <= 3; $i++) {
            $this->upload($owner, $entity)->assertCreated();
        }

        $this->assertSame(3, MediaFile::count());

        $fourth = $this->upload($owner, $entity);

        $fourth->assertStatus(403);
        $this->assertSame('gallery_max_photos', $fourth->json('feature'));
        $this->assertSame(3, $fourth->json('limit'));

        // PEMBANDING: foto ke-4 ditolak tidak berarti baris ke-4
        // tercatat lalu "ditolak tampil" — ia tidak pernah tersimpan
        // sama sekali.
        $this->assertSame(3, MediaFile::count());
    }

    /**
     * Dua entitas dalam SATU akun, paket berbeda — satu Free (limit
     * 3 lewat seeder/konfigurasi default di sini: limit numerik
     * eksplisit), satu berlangganan paket dengan limit lebih besar
     * (`Subscription::factory()->active()`). Batas masing-masing
     * WAJIB berbeda saat diuji lewat endpoint upload yang sama.
     * Invarian CLAUDE.md "langganan milik entitas, bukan akun" —
     * test satu entitas akan lolos walau batasnya diambil dari akun.
     */
    public function test_two_entities_under_one_account_different_plans_hit_different_limits_via_http(): void
    {
        Storage::fake('r2');

        $defaultPlan = Plan::factory()->default()->create();
        $defaultPlan->features()->attach($this->galleryFeature()->id, ['value' => 3, 'enabled' => true]);

        $bigPlan = $this->planWithGalleryLimit(30);

        $account = User::factory()->create();

        $freeEntity = Entity::factory()->create();
        $paidEntity = Entity::factory()->create();

        $ownerRole = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
        $permission = Permission::firstOrCreate(
            ['slug' => 'entity.gallery.manage'],
            ['scope' => 'entity', 'description' => 'Kelola galeri']
        );
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $ownerRole->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);

        foreach ([$freeEntity, $paidEntity] as $entity) {
            EntityMember::create([
                'entity_id' => $entity->id,
                'user_id' => $account->id,
                'entity_role_id' => $ownerRole->id,
                'accepted_at' => now(),
            ]);
        }

        Subscription::factory()->active()->create([
            'entity_id' => $paidEntity->id,
            'plan_id' => $bigPlan->id,
        ]);

        // Entitas Free: foto ke-3 lolos, ke-4 ditolak.
        for ($i = 1; $i <= 3; $i++) {
            $this->upload($account, $freeEntity)->assertCreated();
        }
        $freeFourth = $this->upload($account, $freeEntity);
        $freeFourth->assertStatus(403);
        $this->assertSame(3, $freeFourth->json('limit'));

        // Entitas berlangganan dalam AKUN YANG SAMA: foto ke-4 justru
        // LOLOS, karena batasnya 30, bukan 3 — kalau batas diambil
        // dari akun (bukan entitas) ini akan ikut 403.
        $paidFourth = $this->upload($account, $paidEntity);
        $paidFourth->assertCreated();

        // PEMBANDING akhir: 3 foto tersimpan untuk entitas Free, 1
        // foto tersimpan untuk entitas berbayar — total 4 baris,
        // bukan 3 (yang akan terjadi kalau batas 3 diterapkan ke
        // akun, bukan per-entitas).
        $this->assertSame(3, DB::table('entity_media')->where('entity_id', $freeEntity->id)->count());
        $this->assertSame(1, DB::table('entity_media')->where('entity_id', $paidEntity->id)->count());
    }
}
