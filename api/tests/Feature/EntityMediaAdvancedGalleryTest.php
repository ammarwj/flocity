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
use App\Models\PlatformRole;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 4 Tahap 4 — galeri lanjutan (docs/phase4-progress.md "Tahap 4
 * — Galeri lanjutan"): urutkan, keterangan, cover. Plus penutupan
 * bypass staf platform di `EntityMediaPolicy` (keputusan user
 * 2026-12-11, menyelaraskan dengan `EntityCatalogItemPolicy`/
 * `EntityArticlePolicy`, Phase4CatalogArticleSecurityTest). Setiap
 * test di sini adalah PEMBANDING, bukan assert tunggal (CLAUDE.md
 * "Testing").
 */
class EntityMediaAdvancedGalleryTest extends TestCase
{
    use RefreshDatabase;

    private function permission(string $slug, string $scope = 'entity'): Permission
    {
        return Permission::firstOrCreate(['slug' => $slug], ['scope' => $scope, 'description' => $slug]);
    }

    private function feature(string $key, string $type): Feature
    {
        return Feature::firstOrCreate(['key' => $key], ['name' => $key, 'type' => $type, 'unit' => null]);
    }

    /**
     * @param  array<string, bool>  $booleans
     * @param  array<string, int>  $limits
     */
    private function givePlan(Entity $entity, array $booleans = [], array $limits = ['gallery_max_photos' => 300]): void
    {
        $plan = Plan::factory()->create(['slug' => 'probe-'.uniqid()]);

        foreach ($booleans as $key => $enabled) {
            $plan->features()->attach($this->feature($key, 'boolean')->id, ['value' => 0, 'enabled' => $enabled]);
        }

        foreach ($limits as $key => $value) {
            $plan->features()->attach($this->feature($key, 'limit')->id, ['value' => $value, 'enabled' => true]);
        }

        Subscription::factory()->active()->create(['entity_id' => $entity->id, 'plan_id' => $plan->id]);
    }

    /**
     * @return array{0: User, 1: Entity}
     */
    private function ownerWithEntity(array $booleans = [], array $limits = ['gallery_max_photos' => 300]): array
    {
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);

        foreach (['entity.gallery.manage'] as $slug) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $role->id,
                'role_scope' => 'entity',
                'permission_id' => $this->permission($slug)->id,
                'created_at' => now(),
            ]);
        }

        $user = User::factory()->create();
        $entity = Entity::factory()->published()->create(['created_by' => $user->id]);

        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        $this->givePlan($entity, $booleans, $limits);

        return [$user, $entity];
    }

    private function mediaFor(Entity $entity, int $sortOrder = 0, string $collection = 'gallery'): EntityMedia
    {
        return EntityMedia::create([
            'entity_id' => $entity->id,
            'media_file_id' => MediaFile::create([
                'disk' => 'r2',
                'path' => 'entities/'.$entity->ulid.'/gallery/'.uniqid().'.webp',
                'mime' => 'image/webp',
                'size_bytes' => 2048,
                'checksum' => uniqid(),
            ])->id,
            'collection' => $collection,
            'sort_order' => $sortOrder,
        ]);
    }

    private function platformSuperAdmin(): User
    {
        $role = PlatformRole::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin']);

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'platform',
            'permission_id' => $this->permission('entities.manage', 'platform')->id,
            'created_at' => now(),
        ]);

        return User::factory()->create(['platform_role_id' => $role->id]);
    }

    // ------------------------------------------------------------------
    // A. Bypass staf platform di EntityMediaPolicy — ditutup
    // ------------------------------------------------------------------

    public function test_platform_super_admin_cannot_write_gallery_of_an_entity_it_does_not_belong_to(): void
    {
        $super = $this->platformSuperAdmin();
        [$owner, $entity] = $this->ownerWithEntity();
        $media = $this->mediaFor($entity);

        $captionAsSuper = $this->actingAs($super, 'api')
            ->putJson("/api/entities/{$entity->ulid}/media/{$media->mediaFile->ulid}", ['caption' => 'Disisipkan staf platform']);
        $reorderAsSuper = $this->actingAs($super, 'api')
            ->putJson("/api/entities/{$entity->ulid}/media/reorder", [
                'items' => [['media_ulid' => $media->mediaFile->ulid, 'sort_order' => 9]],
            ]);
        $deleteAsSuper = $this->actingAs($super, 'api')
            ->deleteJson("/api/entities/{$entity->ulid}/media/{$media->mediaFile->ulid}");

        // Pembanding: owner entitas yang sama, aksi yang sama -> lolos.
        $captionAsOwner = $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entity->ulid}/media/{$media->mediaFile->ulid}", ['caption' => 'Ditulis pemilik']);

        $captionAsSuper->assertForbidden();
        $reorderAsSuper->assertForbidden();
        $deleteAsSuper->assertForbidden();
        $captionAsOwner->assertOk();

        $this->assertSame('Ditulis pemilik', $media->fresh()->caption);
        $this->assertSame(0, $media->fresh()->sort_order);
        $this->assertDatabaseHas('entity_media', ['id' => $media->id]);
    }

    public function test_platform_super_admin_cannot_create_gallery_entries_of_a_foreign_entity(): void
    {
        $super = $this->platformSuperAdmin();
        [$owner, $entity] = $this->ownerWithEntity();

        $png = function () {
            $im = imagecreatetruecolor(10, 10);
            imagefill($im, 0, 0, imagecolorallocate($im, 1, 2, 3));
            ob_start();
            imagepng($im);
            $bytes = ob_get_clean();
            imagedestroy($im);
            $tmp = tempnam(sys_get_temp_dir(), 'png');
            file_put_contents($tmp, $bytes);

            return new UploadedFile($tmp, 'foto.png', 'image/png', null, true);
        };

        $asSuper = $this->actingAs($super, 'api')->postJson("/api/entities/{$entity->ulid}/media", [
            'collection' => 'gallery',
            'file' => $png(),
        ]);

        // Pembanding: owner entitas yang sama, payload yang sama -> 201.
        $asOwner = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/media", [
            'collection' => 'gallery',
            'file' => $png(),
        ]);

        $asSuper->assertForbidden();
        $asOwner->assertStatus(201);
    }

    /**
     * Sabotase wajib: pasang kembali `before()` platform di
     * `EntityMediaPolicy`, buktikan test di atas MEMERAH, lalu
     * kembalikan. Dicatat di sini sebagai dokumentasi niat — eksekusi
     * sabotase dilakukan manual (edit sementara + jalankan test ini +
     * revert), bukan lewat kode yang disimpan permanen.
     */
    public function test_documents_the_before_bypass_this_suite_guards_against(): void
    {
        $this->assertTrue(true, 'Lihat docblock test_platform_super_admin_cannot_write_gallery_* — sabotase before() memerahkannya (lihat laporan).');
    }

    // ------------------------------------------------------------------
    // B. Reorder — isolasi, batas ukuran, keunikan, urutan publik
    // ------------------------------------------------------------------

    public function test_reorder_rejects_a_media_ulid_belonging_to_another_entity(): void
    {
        [$ownerA, $entityA] = $this->ownerWithEntity();
        [, $entityB] = $this->ownerWithEntity();

        $mediaA = $this->mediaFor($entityA, 0);
        $mediaB = $this->mediaFor($entityB, 0);

        $mixed = $this->actingAs($ownerA, 'api')->putJson("/api/entities/{$entityA->ulid}/media/reorder", [
            'items' => [
                ['media_ulid' => $mediaA->mediaFile->ulid, 'sort_order' => 1],
                ['media_ulid' => $mediaB->mediaFile->ulid, 'sort_order' => 0],
            ],
        ]);

        // Pembanding: urutan yang HANYA menyebut milik sendiri -> lolos,
        // dan NOL baris milik entitas lain berubah oleh percobaan di atas.
        $ownOnly = $this->actingAs($ownerA, 'api')->putJson("/api/entities/{$entityA->ulid}/media/reorder", [
            'items' => [['media_ulid' => $mediaA->mediaFile->ulid, 'sort_order' => 5]],
        ]);

        $mixed->assertStatus(422)->assertJsonValidationErrors('items');
        $ownOnly->assertNoContent();
        $this->assertSame(5, $mediaA->fresh()->sort_order);
        $this->assertSame(0, $mediaB->fresh()->sort_order, 'Reorder yang ditolak tidak boleh mengubah satu pun baris, termasuk milik entitas lain.');
    }

    public function test_reorder_rejects_an_oversized_items_array_but_accepts_one_within_the_cap(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $items = [];
        for ($i = 0; $i < 201; $i++) {
            $items[] = $this->mediaFor($entity, $i);
        }

        $rows = [];
        foreach ($items as $index => $media) {
            $rows[] = ['media_ulid' => $media->mediaFile->ulid, 'sort_order' => $index];
        }

        $tooMany = $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entity->ulid}/media/reorder", ['items' => $rows]);

        $withinCap = $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entity->ulid}/media/reorder", ['items' => array_slice($rows, 0, 200)]);

        $tooMany->assertStatus(422)->assertJsonValidationErrors('items');
        $withinCap->assertNoContent();
    }

    public function test_reorder_rejects_the_same_media_repeated_but_accepts_distinct_media(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $a = $this->mediaFor($entity, 0);
        $b = $this->mediaFor($entity, 1);

        $repeated = $this->actingAs($owner, 'api')->putJson("/api/entities/{$entity->ulid}/media/reorder", [
            'items' => [
                ['media_ulid' => $a->mediaFile->ulid, 'sort_order' => 0],
                ['media_ulid' => $a->mediaFile->ulid, 'sort_order' => 1],
            ],
        ]);

        $distinct = $this->actingAs($owner, 'api')->putJson("/api/entities/{$entity->ulid}/media/reorder", [
            'items' => [
                ['media_ulid' => $a->mediaFile->ulid, 'sort_order' => 9],
                ['media_ulid' => $b->mediaFile->ulid, 'sort_order' => 8],
            ],
        ]);

        $repeated->assertStatus(422);
        $distinct->assertNoContent();
        $this->assertSame(8, $b->fresh()->sort_order);
    }

    /**
     * Urutan yang disimpan menentukan urutan yang TAMPIL. Pembanding:
     * urutan sebelum vs sesudah diubah, dibaca dari profil publik.
     */
    public function test_reorder_is_reflected_in_public_gallery_order(): void
    {
        [$owner, $entity] = $this->ownerWithEntity(limits: ['gallery_max_photos' => 10]);
        $first = $this->mediaFor($entity, 0);
        $second = $this->mediaFor($entity, 1);
        $first->update(['caption' => 'Foto Pertama']);
        $second->update(['caption' => 'Foto Kedua']);

        $before = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();
        $this->assertSame('Foto Pertama', $before->json('data.gallery.0.caption'));

        $this->actingAs($owner, 'api')->putJson("/api/entities/{$entity->ulid}/media/reorder", [
            'items' => [
                ['media_ulid' => $first->mediaFile->ulid, 'sort_order' => 1],
                ['media_ulid' => $second->mediaFile->ulid, 'sort_order' => 0],
            ],
        ])->assertNoContent();

        $after = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();
        $this->assertSame('Foto Kedua', $after->json('data.gallery.0.caption'), 'Urutan publik wajib mengikuti sort_order baru, bukan urutan id/insert.');
    }

    /**
     * Downgrade memotong N pertama MENURUT URUTAN BARU, bukan menurut
     * `id`. Pemilik yang menurunkan paket bisa MEMILIH foto mana yang
     * tetap tampil dengan mengurutkannya (docs/phase4-progress.md
     * "Tahap 4"). Pembanding: baris di database (tidak terhapus) vs
     * yang tampil publik, lalu upgrade lagi -> yang tersembunyi
     * kembali muncul.
     */
    public function test_downgrade_hides_by_new_order_not_insertion_order_and_upgrade_restores_it(): void
    {
        $defaultPlan = Plan::factory()->default()->create();
        $defaultPlan->features()->attach($this->feature('gallery_max_photos', 'limit')->id, ['value' => 1, 'enabled' => true]);

        $bigPlan = Plan::factory()->create();
        $bigPlan->features()->attach($this->feature('gallery_max_photos', 'limit')->id, ['value' => 10, 'enabled' => true]);

        $entity = Entity::factory()->published()->create();
        $subscription = Subscription::factory()->active()->create(['entity_id' => $entity->id, 'plan_id' => $bigPlan->id]);

        $insertedFirst = $this->mediaFor($entity, 0);
        $insertedSecond = $this->mediaFor($entity, 1);
        $insertedFirst->update(['caption' => 'Dimasukkan Duluan']);
        $insertedSecond->update(['caption' => 'Dimasukkan Belakangan']);

        // Pemilik mengurutkan ulang supaya yang tampil sesudah
        // downgrade adalah yang "Dimasukkan Belakangan" (sort_order
        // lebih kecil), bukan yang pertama diinsert.
        DB::table('entity_media')->where('id', $insertedFirst->id)->update(['sort_order' => 1]);
        DB::table('entity_media')->where('id', $insertedSecond->id)->update(['sort_order' => 0]);

        $subscription->update(['ends_at' => now()->subDays(10), 'status' => 'expired']);

        // SISI 1: nol baris terhapus akibat downgrade.
        $this->assertSame(2, DB::table('entity_media')->where('entity_id', $entity->id)->count());

        // SISI 2: yang tampil publik adalah 1 foto -> yang sort_order
        // TERKECIL, "Dimasukkan Belakangan" -- bukan "Dimasukkan Duluan".
        $afterDowngrade = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();
        $this->assertCount(1, $afterDowngrade->json('data.gallery'));
        $this->assertSame('Dimasukkan Belakangan', $afterDowngrade->json('data.gallery.0.caption'));

        // Upgrade lagi -> foto yang tersembunyi kembali muncul, nol
        // baris baru, nol baris hilang.
        $subscription->update(['plan_id' => $bigPlan->id, 'ends_at' => now()->addDays(20), 'status' => 'active']);

        $afterUpgrade = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();
        $this->assertCount(2, $afterUpgrade->json('data.gallery'));
        $this->assertSame(2, DB::table('entity_media')->where('entity_id', $entity->id)->count());
    }

    // ------------------------------------------------------------------
    // C. Keterangan (caption) — batas panjang, tipe
    // ------------------------------------------------------------------

    public function test_caption_over_the_cap_is_rejected_but_at_the_cap_is_accepted(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $media = $this->mediaFor($entity);

        $over = $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entity->ulid}/media/{$media->mediaFile->ulid}", ['caption' => str_repeat('A', 501)]);
        $atCap = $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entity->ulid}/media/{$media->mediaFile->ulid}", ['caption' => str_repeat('A', 500)]);

        $over->assertStatus(422)->assertJsonValidationErrors('caption');
        $atCap->assertOk();
        $this->assertSame(500, strlen((string) $media->fresh()->caption));
    }

    public function test_caption_as_array_is_rejected_with_422_not_500(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $media = $this->mediaFor($entity);

        $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entity->ulid}/media/{$media->mediaFile->ulid}", ['caption' => ['x', 'y']])
            ->assertStatus(422);
    }

    public function test_caption_update_for_media_of_another_entity_is_not_found_under_the_wrong_entity_path(): void
    {
        [$owner, $entityA] = $this->ownerWithEntity();
        [, $entityB] = $this->ownerWithEntity();
        $mediaOfB = $this->mediaFor($entityB);

        $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entityA->ulid}/media/{$mediaOfB->mediaFile->ulid}", ['caption' => 'Dicuri'])
            ->assertNotFound();

        $this->assertNotSame('Dicuri', $mediaOfB->fresh()->caption);
    }

    // ------------------------------------------------------------------
    // D. Cover — gate `custom_cover`
    // ------------------------------------------------------------------

    public function test_custom_cover_upload_is_gated_by_feature_across_two_entities_of_the_same_account(): void
    {
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $this->permission('entity.gallery.manage')->id,
            'created_at' => now(),
        ]);

        $owner = User::factory()->create();

        $withoutCover = Entity::factory()->published()->create(['created_by' => $owner->id]);
        EntityMember::create(['entity_id' => $withoutCover->id, 'user_id' => $owner->id, 'entity_role_id' => $role->id, 'accepted_at' => now()]);
        $this->givePlan($withoutCover, ['custom_cover' => false]);

        $withCover = Entity::factory()->published()->create(['created_by' => $owner->id]);
        EntityMember::create(['entity_id' => $withCover->id, 'user_id' => $owner->id, 'entity_role_id' => $role->id, 'accepted_at' => now()]);
        $this->givePlan($withCover, ['custom_cover' => true]);

        $im = imagecreatetruecolor(10, 10);
        imagefill($im, 0, 0, imagecolorallocate($im, 1, 2, 3));
        ob_start();
        imagepng($im);
        $bytes = ob_get_clean();
        imagedestroy($im);

        $makeFile = function () use ($bytes) {
            $tmp = tempnam(sys_get_temp_dir(), 'png');
            file_put_contents($tmp, $bytes);

            return new UploadedFile($tmp, 'cover.png', 'image/png', null, true);
        };

        $rejected = $this->actingAs($owner, 'api')->postJson("/api/entities/{$withoutCover->ulid}/media", [
            'collection' => 'cover',
            'file' => $makeFile(),
        ]);
        $accepted = $this->actingAs($owner, 'api')->postJson("/api/entities/{$withCover->ulid}/media", [
            'collection' => 'cover',
            'file' => $makeFile(),
        ]);

        $rejected->assertStatus(403)->assertJsonPath('feature', 'custom_cover');
        $accepted->assertStatus(201);

        // Pembanding tambahan: galeri biasa TIDAK digerbangi
        // `custom_cover` sama sekali, pada entitas yang SAMA yang baru
        // ditolak cover-nya.
        $this->actingAs($owner, 'api')->postJson("/api/entities/{$withoutCover->ulid}/media", [
            'collection' => 'gallery',
            'file' => $makeFile(),
        ])->assertStatus(201);
    }

    // ------------------------------------------------------------------
    // E. Izin per-anggota, bukan nama role — endpoint BARU (reorder/caption)
    // ------------------------------------------------------------------

    public function test_member_with_gallery_permission_can_reorder_and_set_caption_but_member_without_it_cannot(): void
    {
        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        $operatorRole = EntityRole::factory()->create(['slug' => 'operator']);
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $ownerRole->id,
            'role_scope' => 'entity',
            'permission_id' => $this->permission('entity.gallery.manage')->id,
            'created_at' => now(),
        ]);
        // operatorRole sengaja TIDAK diberi izin dari role.

        $entity = Entity::factory()->published()->create();
        $this->givePlan($entity);

        $owner = User::factory()->create();
        EntityMember::create(['entity_id' => $entity->id, 'user_id' => $owner->id, 'entity_role_id' => $ownerRole->id, 'accepted_at' => now()]);

        $operator = User::factory()->create();
        EntityMember::create(['entity_id' => $entity->id, 'user_id' => $operator->id, 'entity_role_id' => $operatorRole->id, 'accepted_at' => now()]);

        $media = $this->mediaFor($entity);

        $operatorReorder = $this->actingAs($operator, 'api')->putJson("/api/entities/{$entity->ulid}/media/reorder", [
            'items' => [['media_ulid' => $media->mediaFile->ulid, 'sort_order' => 5]],
        ]);
        $ownerReorder = $this->actingAs($owner, 'api')->putJson("/api/entities/{$entity->ulid}/media/reorder", [
            'items' => [['media_ulid' => $media->mediaFile->ulid, 'sort_order' => 5]],
        ]);

        $operatorReorder->assertForbidden();
        $ownerReorder->assertNoContent();
        $this->assertSame(5, $media->fresh()->sort_order);
    }

    /**
     * `deny` per-anggota mengalahkan grant dari role — dua anggota
     * ber-role SAMA yang role-nya mengizinkan, satu di-`deny`.
     */
    public function test_deny_override_blocks_reorder_even_though_the_role_grants_it(): void
    {
        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $ownerRole->id,
            'role_scope' => 'entity',
            'permission_id' => $this->permission('entity.gallery.manage')->id,
            'created_at' => now(),
        ]);

        $entity = Entity::factory()->published()->create();
        $this->givePlan($entity);

        $denied = User::factory()->create();
        $deniedMember = EntityMember::create(['entity_id' => $entity->id, 'user_id' => $denied->id, 'entity_role_id' => $ownerRole->id, 'accepted_at' => now()]);
        DB::table('entity_member_permissions')->insert([
            'entity_member_id' => $deniedMember->id,
            'permission_id' => $this->permission('entity.gallery.manage')->id,
            'effect' => 'deny',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $allowed = User::factory()->create();
        EntityMember::create(['entity_id' => $entity->id, 'user_id' => $allowed->id, 'entity_role_id' => $ownerRole->id, 'accepted_at' => now()]);

        $media = $this->mediaFor($entity);

        $deniedResponse = $this->actingAs($denied, 'api')->putJson("/api/entities/{$entity->ulid}/media/reorder", [
            'items' => [['media_ulid' => $media->mediaFile->ulid, 'sort_order' => 7]],
        ]);
        $allowedResponse = $this->actingAs($allowed, 'api')->putJson("/api/entities/{$entity->ulid}/media/reorder", [
            'items' => [['media_ulid' => $media->mediaFile->ulid, 'sort_order' => 7]],
        ]);

        $deniedResponse->assertForbidden();
        $allowedResponse->assertNoContent();
    }

    // ------------------------------------------------------------------
    // F. Rate limit bernama, per akun
    // ------------------------------------------------------------------

    public function test_gallery_writes_are_rate_limited_per_account_not_globally(): void
    {
        [$ownerA, $entityA] = $this->ownerWithEntity();
        [$ownerB, $entityB] = $this->ownerWithEntity();
        $mediaA = $this->mediaFor($entityA);
        $mediaB = $this->mediaFor($entityB);

        $last = 200;
        for ($i = 0; $i < 61; $i++) {
            $last = $this->actingAs($ownerA, 'api')
                ->putJson("/api/entities/{$entityA->ulid}/media/{$mediaA->mediaFile->ulid}", ['caption' => 'C'.$i])
                ->status();
        }

        $this->assertSame(429, $last, 'Endpoint tulis galeri harus punya rate limit.');

        $this->actingAs($ownerB, 'api')
            ->putJson("/api/entities/{$entityB->ulid}/media/{$mediaB->mediaFile->ulid}", ['caption' => 'Boleh'])
            ->assertOk();
    }

    public function test_every_new_media_route_uses_a_named_limiter(): void
    {
        $unnamed = [];

        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_contains($uri, 'media')) {
                continue;
            }

            $hasNamedThrottle = false;
            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware) || ! str_starts_with($middleware, 'throttle:')) {
                    continue;
                }
                $hasNamedThrottle = true;
                if (preg_match('/^throttle:\d/', $middleware)) {
                    $unnamed[] = $route->methods()[0].' '.$uri.' ('.$middleware.')';
                }
            }

            if (str_contains($uri, 'reorder') || preg_match('#media/\{mediaUlid\}$#', $uri)) {
                $this->assertTrue($hasNamedThrottle, "Rute tulis galeri tanpa throttle: {$uri}");
            }
        }

        $this->assertSame([], $unnamed, 'Nol throttle literal tak bernama baru di rute media: '.implode(', ', $unnamed));
    }
}
