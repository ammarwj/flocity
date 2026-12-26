<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityCatalogItem;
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
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Test pembanding Phase 4 Tahap 2 — katalog produk & layanan
 * (docs/phase4-progress.md "Tahap 2"). Mengikuti pola pembanding yang
 * sudah terbukti (bukan "assert satu sisi"): setiap invarian diuji
 * dengan DUA subjek yang beda tepat satu variabel.
 */
class EntityCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function permission(string $slug): Permission
    {
        return Permission::firstOrCreate(
            ['slug' => $slug],
            ['scope' => 'entity', 'description' => $slug]
        );
    }

    private function catalogFeature(): Feature
    {
        return Feature::firstOrCreate(
            ['key' => 'catalog'],
            ['name' => 'Katalog produk atau layanan', 'type' => 'boolean', 'unit' => null]
        );
    }

    private function catalogMaxItemsFeature(): Feature
    {
        return Feature::firstOrCreate(
            ['key' => 'catalog_max_items'],
            ['name' => 'Jumlah produk dan layanan katalog', 'type' => 'limit', 'unit' => 'item']
        );
    }

    /**
     * Paket dengan `catalog` + `catalog_max_items` disetel bebas,
     * dipasang sebagai langganan AKTIF entitas.
     */
    private function givePlan(Entity $entity, bool $catalogEnabled, int $maxItems): void
    {
        $plan = Plan::factory()->create(['slug' => 'probe-'.Str::random(8)]);
        $plan->features()->attach($this->catalogFeature()->id, ['value' => 0, 'enabled' => $catalogEnabled]);
        $plan->features()->attach($this->catalogMaxItemsFeature()->id, ['value' => $maxItems, 'enabled' => true]);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);
    }

    /**
     * @return array{0: User, 1: Entity}
     */
    private function ownerWithEntity(bool $catalogEnabled = true, int $maxItems = 10, string $status = 'published'): array
    {
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $this->permission('entity.catalog.manage')->id,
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
            'name' => 'Entitas Katalog',
            'primary_category_id' => $category->id,
            'status' => $status,
            'published_at' => $status === 'published' ? now() : null,
            'created_by' => $user->id,
        ]);

        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        $this->givePlan($entity, $catalogEnabled, $maxItems);

        return [$user, $entity];
    }

    private function createItem(Entity $entity, array $overrides = []): EntityCatalogItem
    {
        return $entity->entityCatalogItems()->create([
            ...[
                'type' => 'product',
                'name' => 'Item '.Str::random(5),
                'sort_order' => 0,
            ],
            ...$overrides,
        ]);
    }

    // --- Gate paket: boolean -------------------------------------------------

    public function test_plan_without_catalog_feature_is_forbidden_but_with_feature_allowed(): void
    {
        [$ownerWithout, $entityWithout] = $this->ownerWithEntity(catalogEnabled: false);
        [$ownerWith, $entityWith] = $this->ownerWithEntity(catalogEnabled: true);

        $denied = $this->actingAs($ownerWithout, 'api')
            ->postJson("/api/entities/{$entityWithout->ulid}/catalog", [
                'type' => 'product',
                'name' => 'Kopi Susu',
            ]);

        $allowed = $this->actingAs($ownerWith, 'api')
            ->postJson("/api/entities/{$entityWith->ulid}/catalog", [
                'type' => 'product',
                'name' => 'Kopi Susu',
            ]);

        $denied->assertStatus(403);
        $this->assertSame('catalog', $denied->json('feature'), 'Penolakan paket wajib menyebut feature.');

        $allowed->assertStatus(201);
    }

    // --- Gate paket: limit ----------------------------------------------------

    public function test_catalog_max_items_limit_enforced_item_by_item(): void
    {
        [$owner, $entity] = $this->ownerWithEntity(maxItems: 2);

        $first = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product', 'name' => 'Item 1',
        ]);
        $second = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product', 'name' => 'Item 2',
        ]);
        $third = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product', 'name' => 'Item 3',
        ]);

        $first->assertStatus(201);
        $second->assertStatus(201);
        $third->assertStatus(403);
        $this->assertSame('catalog_max_items', $third->json('feature'));
        $this->assertSame(2, $third->json('limit'));

        $this->assertSame(2, EntityCatalogItem::where('entity_id', $entity->id)->count());
    }

    // --- Wewenang: owner vs anggota tanpa izin, lalu deny override -----------

    public function test_owner_vs_member_without_catalog_permission(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $operatorRole = EntityRole::firstOrCreate(['slug' => 'operator'], ['name' => 'Operator']);
        // Operator SENGAJA tidak diberi entity.catalog.manage di lantai role.

        $plainOperator = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $plainOperator->id,
            'entity_role_id' => $operatorRole->id,
            'accepted_at' => now(),
        ]);

        $ownerResponse = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product', 'name' => 'Milik Owner',
        ]);
        $memberResponse = $this->actingAs($plainOperator, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product', 'name' => 'Dicoba Operator',
        ]);

        $ownerResponse->assertStatus(201);
        $memberResponse->assertStatus(403);
        $this->assertArrayNotHasKey('feature', $memberResponse->json(), '403 izin polos tidak boleh menyebut feature.');
    }

    public function test_deny_override_blocks_member_whose_role_would_otherwise_allow(): void
    {
        [, $entity] = $this->ownerWithEntity();

        $operatorRole = EntityRole::firstOrCreate(['slug' => 'operator-deny'], ['name' => 'Operator Deny']);

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $operatorRole->id,
            'role_scope' => 'entity',
            'permission_id' => $this->permission('entity.catalog.manage')->id,
            'created_at' => now(),
        ]);

        $deniedUser = User::factory()->create();
        $member = EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $deniedUser->id,
            'entity_role_id' => $operatorRole->id,
            'accepted_at' => now(),
        ]);

        DB::table('entity_member_permissions')->insert([
            'entity_member_id' => $member->id,
            'permission_id' => $this->permission('entity.catalog.manage')->id,
            'effect' => 'deny',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($deniedUser, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product', 'name' => 'Harus Ditolak',
        ]);

        $response->assertStatus(403);
    }

    // --- Isolasi antarentitas ---------------------------------------------

    public function test_account_cannot_write_catalog_of_another_accounts_entity(): void
    {
        [, $entityB] = $this->ownerWithEntity();
        [$ownerA, $entityA] = $this->ownerWithEntity();

        $toOwn = $this->actingAs($ownerA, 'api')->postJson("/api/entities/{$entityA->ulid}/catalog", [
            'type' => 'product', 'name' => 'Punya Sendiri',
        ]);
        $toForeign = $this->actingAs($ownerA, 'api')->postJson("/api/entities/{$entityB->ulid}/catalog", [
            'type' => 'product', 'name' => 'Nyelonong',
        ]);

        $toOwn->assertStatus(201);
        $this->assertContains($toForeign->status(), [403, 404]);
    }

    // --- Bentuk katalog di profil publik ------------------------------------

    public function test_layout_changes_public_profile_of_that_entity_only(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        [, $other] = $this->ownerWithEntity();
        $url = "/api/entities/{$entity->ulid}/catalog/layout";

        $this->getJson("/api/entities/{$entity->slug}/public")->assertOk()->assertJsonPath('data.catalog_layout', 'list');

        $this->actingAs($owner, 'api')->putJson($url, ['layout' => 'grid'])
            ->assertOk()
            ->assertJsonPath('data.catalog_layout', 'grid');

        $this->getJson("/api/entities/{$entity->slug}/public")->assertJsonPath('data.catalog_layout', 'grid');
        $this->getJson("/api/entities/{$other->slug}/public")->assertJsonPath('data.catalog_layout', 'list');

        $this->actingAs($owner, 'api')->putJson($url, ['layout' => 'carousel'])->assertStatus(422)->assertJsonValidationErrors('layout');
        $this->assertSame('grid', $entity->fresh()->catalog_layout);
    }

    /** Dua operator ber-role sama: hanya yang diberi izin yang bisa; pemilik entitas lain ditolak. */
    public function test_layout_requires_catalog_permission_on_that_entity(): void
    {
        [, $entity] = $this->ownerWithEntity();
        [$otherOwner] = $this->ownerWithEntity();
        $role = EntityRole::firstOrCreate(['slug' => 'operator'], ['name' => 'Operator']);

        [$plain, $granted] = array_map(function () use ($entity, $role): EntityMember {
            return EntityMember::create([
                'entity_id' => $entity->id,
                'user_id' => User::factory()->create()->id,
                'entity_role_id' => $role->id,
                'accepted_at' => now(),
            ]);
        }, [0, 1]);

        DB::table('entity_member_permissions')->insert([
            'entity_member_id' => $granted->id,
            'permission_id' => $this->permission('entity.catalog.manage')->id,
            'effect' => 'grant',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $put = fn (User $user) => $this->actingAs($user, 'api')
            ->putJson("/api/entities/{$entity->ulid}/catalog/layout", ['layout' => 'grid']);

        $put(User::findOrFail($plain->user_id))->assertStatus(403);
        $put($otherOwner)->assertStatus(403);
        $this->assertSame('list', $entity->fresh()->catalog_layout);

        $put(User::findOrFail($granted->user_id))->assertOk();
        $this->assertSame('grid', $entity->fresh()->catalog_layout);
    }

    // --- Downgrade menyembunyikan, tidak menghapus -------------------------

    public function test_downgrade_hides_items_from_public_but_keeps_rows_and_restores_on_upgrade(): void
    {
        $bigPlan = Plan::factory()->create(['slug' => 'big-'.Str::random(6)]);
        $bigPlan->features()->attach($this->catalogFeature()->id, ['value' => 0, 'enabled' => true]);
        $bigPlan->features()->attach($this->catalogMaxItemsFeature()->id, ['value' => 30, 'enabled' => true]);

        $smallPlan = Plan::factory()->default()->create(['slug' => 'small-'.Str::random(6)]);
        $smallPlan->features()->attach($this->catalogFeature()->id, ['value' => 0, 'enabled' => true]);
        $smallPlan->features()->attach($this->catalogMaxItemsFeature()->id, ['value' => 3, 'enabled' => true]);

        $entity = Entity::factory()->published()->create();

        $subscription = Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $bigPlan->id,
        ]);

        for ($i = 0; $i < 10; $i++) {
            $this->createItem($entity, ['sort_order' => $i]);
        }

        $this->assertSame(10, EntityCatalogItem::where('entity_id', $entity->id)->count());

        $publicBefore = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();
        $this->assertCount(10, $publicBefore->json('data.catalog'));

        // Downgrade: langganan kedaluwarsa jauh melewati grace -> jatuh ke paket default (limit 3).
        $subscription->update(['ends_at' => now()->subDays(30)]);

        $this->assertSame(10, EntityCatalogItem::where('entity_id', $entity->id)->count(), 'Downgrade menghapus baris — ini bug.');

        $publicAfter = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();
        $this->assertCount(3, $publicAfter->json('data.catalog'), 'Tampilan publik tidak terpotong sesuai limit paket baru.');

        // Upgrade lagi -> item yang tersembunyi kembali muncul.
        $subscription->update(['plan_id' => $bigPlan->id, 'ends_at' => now()->addDays(20)]);

        $publicRestored = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();
        $this->assertCount(10, $publicRestored->json('data.catalog'), 'Item yang tersembunyi tidak kembali muncul sesudah upgrade.');
    }

    // --- Upload gambar item --------------------------------------------------

    public function test_image_upload_too_large_is_rejected_422(): void
    {
        Storage::fake('r2');
        [$owner, $entity] = $this->ownerWithEntity();
        $item = $this->createItem($entity);

        $response = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/catalog/{$item->ulid}/image", [
                'file' => UploadedFile::fake()->create('besar.png', 11 * 1024, 'image/png'),
            ]);

        $response->assertStatus(422);
        $this->assertEmpty(Storage::disk('r2')->allFiles());
    }

    public function test_image_upload_svg_is_rejected_422(): void
    {
        Storage::fake('r2');
        [$owner, $entity] = $this->ownerWithEntity();
        $item = $this->createItem($entity);

        $path = tempnam(sys_get_temp_dir(), 'probe').'.svg';
        file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $response = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/catalog/{$item->ulid}/image", [
                'file' => new UploadedFile($path, 'logo.svg', 'image/svg+xml', null, true),
            ]);

        @unlink($path);

        $response->assertStatus(422);
        $this->assertEmpty(Storage::disk('r2')->allFiles());
    }

    public function test_image_upload_lying_extension_is_rejected_422(): void
    {
        Storage::fake('r2');
        [$owner, $entity] = $this->ownerWithEntity();
        $item = $this->createItem($entity);

        $path = tempnam(sys_get_temp_dir(), 'probe').'.webp';
        file_put_contents($path, '<?php echo "bukan gambar"; ?>');

        $response = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/catalog/{$item->ulid}/image", [
                'file' => new UploadedFile($path, 'palsu.webp', 'image/webp', null, true),
            ]);

        @unlink($path);

        $response->assertStatus(422);
        $this->assertEmpty(Storage::disk('r2')->allFiles());
    }

    public function test_valid_image_upload_converts_to_webp(): void
    {
        Storage::fake('r2');
        config(['media.max_edge.catalog' => 300]);
        [$owner, $entity] = $this->ownerWithEntity();
        $item = $this->createItem($entity);

        $response = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/catalog/{$item->ulid}/image", [
                'file' => UploadedFile::fake()->image('wajar.png', 600, 400),
            ]);

        $this->assertContains($response->status(), [200, 201], $response->getContent());

        $stored = Storage::disk('r2')->allFiles();
        $this->assertCount(1, $stored);
        $this->assertStringEndsWith('.webp', $stored[0]);
        $this->assertSame(300, getimagesizefromstring(Storage::disk('r2')->get($stored[0]))[0]);
    }

    /**
     * @group r2-real
     */
    public function test_real_r2_image_upload_is_smaller_webp(): void
    {
        if (! config('filesystems.disks.r2.key') || ! config('filesystems.disks.r2.bucket')) {
            $this->markTestSkipped('Kredensial R2 tidak tersedia di lingkungan ini.');
        }

        [$owner, $entity] = $this->ownerWithEntity();
        $item = $this->createItem($entity);

        $width = 900;
        $height = 900;
        $gd = imagecreatetruecolor($width, $height);
        for ($x = 0; $x < $width; $x += 3) {
            for ($y = 0; $y < $height; $y += 3) {
                $color = imagecolorallocate($gd, ($x * 7) % 256, ($y * 11) % 256, ($x + $y) % 256);
                imagefilledrectangle($gd, $x, $y, $x + 2, $y + 2, $color);
            }
        }
        $tmp = tempnam(sys_get_temp_dir(), 'probe').'.png';
        imagepng($gd, $tmp, 0);
        imagedestroy($gd);

        $incomingBytes = filesize($tmp);

        $response = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/catalog/{$item->ulid}/image", [
                'file' => new UploadedFile($tmp, 'foto-asli.png', 'image/png', null, true),
            ]);

        @unlink($tmp);

        $response->assertStatus(201);

        $mediaFile = MediaFile::find($item->fresh()->media_file_id);

        try {
            $this->assertNotNull($mediaFile);
            $this->assertTrue(Storage::disk('r2')->exists($mediaFile->path));

            $stored = Storage::disk('r2')->get($mediaFile->path);
            $this->assertSame('RIFF', substr($stored, 0, 4));
            $this->assertSame('WEBP', substr($stored, 8, 4));
            $this->assertLessThan($incomingBytes, strlen($stored));
        } finally {
            if ($mediaFile) {
                Storage::disk('r2')->delete($mediaFile->path);
            }
        }
    }

    // --- Validasi price ------------------------------------------------------

    public function test_price_as_array_is_rejected_422_not_500(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $response = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product', 'name' => 'Item', 'price' => ['bukan', 'angka'],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('price');
    }

    public function test_price_as_string_is_rejected_422(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $response = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product', 'name' => 'Item', 'price' => 'lima puluh ribu',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('price');
    }

    public function test_negative_price_is_rejected_422(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $response = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product', 'name' => 'Item', 'price' => -5000,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('price');
    }

    public function test_cta_with_unknown_key_is_rejected_422(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $response = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product', 'name' => 'Item',
            'cta' => ['label' => 'Pesan', 'url' => 'https://wa.me/628123', 'onclick' => 'alert(1)'],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('cta');
    }

    // --- Kebocoran kolom internal di response publik ------------------------

    public function test_public_response_does_not_leak_internal_columns(): void
    {
        $plan = Plan::factory()->default()->create();
        $plan->features()->attach($this->catalogFeature()->id, ['value' => 0, 'enabled' => true]);
        $plan->features()->attach($this->catalogMaxItemsFeature()->id, ['value' => 10, 'enabled' => true]);

        $entity = Entity::factory()->published()->create();
        Subscription::factory()->active()->create(['entity_id' => $entity->id, 'plan_id' => $plan->id]);

        $this->createItem($entity);

        $response = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();

        $catalog = $response->json('data.catalog');
        $this->assertNotEmpty($catalog);

        foreach ($catalog as $row) {
            $this->assertArrayNotHasKey('entity_id', $row);
            $this->assertArrayNotHasKey('media_file_id', $row);
            $this->assertArrayNotHasKey('created_at', $row);
        }
    }

    public function test_draft_entity_catalog_is_not_visible_to_anonymous(): void
    {
        [, $entity] = $this->ownerWithEntity(status: 'draft');
        $this->createItem($entity);

        $this->getJson("/api/entities/{$entity->slug}/public")->assertStatus(404);
    }

    // --- Reorder: kepemilikan, dan nol mutasi saat sebagian gagal -----------

    public function test_reorder_rejects_item_belonging_to_another_entity_and_mutates_nothing(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        [, $otherEntity] = $this->ownerWithEntity();

        $itemA1 = $this->createItem($entity, ['sort_order' => 0]);
        $itemA2 = $this->createItem($entity, ['sort_order' => 1]);
        $foreignItem = $this->createItem($otherEntity, ['sort_order' => 0]);

        $response = $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entity->ulid}/catalog/reorder", [
                'items' => [
                    ['item_ulid' => $itemA1->ulid, 'sort_order' => 5],
                    ['item_ulid' => $foreignItem->ulid, 'sort_order' => 1],
                ],
            ]);

        $response->assertStatus(422);

        $this->assertSame(0, $itemA1->fresh()->sort_order, 'Reorder mengubah baris walau validasi gagal.');
        $this->assertSame(1, $itemA2->fresh()->sort_order);
        $this->assertSame(0, $foreignItem->fresh()->sort_order);
    }

    public function test_reorder_succeeds_when_all_items_belong_to_entity(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $item1 = $this->createItem($entity, ['sort_order' => 0]);
        $item2 = $this->createItem($entity, ['sort_order' => 1]);

        $response = $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entity->ulid}/catalog/reorder", [
                'items' => [
                    ['item_ulid' => $item1->ulid, 'sort_order' => 1],
                    ['item_ulid' => $item2->ulid, 'sort_order' => 0],
                ],
            ]);

        $response->assertNoContent();
        $this->assertSame(1, $item1->fresh()->sort_order);
        $this->assertSame(0, $item2->fresh()->sort_order);
    }

    // --- Gate wewenang langsung di jalur update & destroy ------------------
    //
    // Sengaja terpisah dari test gambar: upload memanggil authorize('update',
    // $item) sebagai efek samping, dan itu TIDAK membuktikan endpoint PUT/DELETE
    // itu sendiri menegakkan Policy yang sama.

    public function test_owner_vs_member_without_catalog_permission_on_update(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $item = $this->createItem($entity, ['name' => 'Sebelum Diubah']);

        $operatorRole = EntityRole::firstOrCreate(['slug' => 'operator'], ['name' => 'Operator']);

        $plainOperator = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $plainOperator->id,
            'entity_role_id' => $operatorRole->id,
            'accepted_at' => now(),
        ]);

        $memberResponse = $this->actingAs($plainOperator, 'api')
            ->putJson("/api/entities/{$entity->ulid}/catalog/{$item->ulid}", [
                'name' => 'Dicoba Operator',
            ]);
        $ownerResponse = $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entity->ulid}/catalog/{$item->ulid}", [
                'name' => 'Diubah Owner',
            ]);

        $memberResponse->assertStatus(403);
        $this->assertArrayNotHasKey('feature', $memberResponse->json(), '403 izin polos tidak boleh menyebut feature.');
        $ownerResponse->assertOk();
        $this->assertSame('Diubah Owner', $item->fresh()->name);
    }

    public function test_owner_vs_member_without_catalog_permission_on_destroy(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $itemForMember = $this->createItem($entity, ['name' => 'Dicoba Hapus Operator']);
        $itemForOwner = $this->createItem($entity, ['name' => 'Dihapus Owner']);

        $operatorRole = EntityRole::firstOrCreate(['slug' => 'operator'], ['name' => 'Operator']);

        $plainOperator = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $plainOperator->id,
            'entity_role_id' => $operatorRole->id,
            'accepted_at' => now(),
        ]);

        $memberResponse = $this->actingAs($plainOperator, 'api')
            ->deleteJson("/api/entities/{$entity->ulid}/catalog/{$itemForMember->ulid}");
        $ownerResponse = $this->actingAs($owner, 'api')
            ->deleteJson("/api/entities/{$entity->ulid}/catalog/{$itemForOwner->ulid}");

        $memberResponse->assertStatus(403);
        $this->assertArrayNotHasKey('feature', $memberResponse->json(), '403 izin polos tidak boleh menyebut feature.');
        $this->assertNotNull(EntityCatalogItem::find($itemForMember->id), 'Operator tanpa izin berhasil menghapus — seharusnya ditolak.');

        $ownerResponse->assertNoContent();
        $this->assertNull(EntityCatalogItem::find($itemForOwner->id));
    }

    public function test_account_cannot_update_or_destroy_catalog_item_of_another_accounts_entity(): void
    {
        [$ownerA, $entityA] = $this->ownerWithEntity();
        [, $entityB] = $this->ownerWithEntity();
        $foreignItem = $this->createItem($entityB, ['name' => 'Milik Entitas B']);

        $updateForeign = $this->actingAs($ownerA, 'api')
            ->putJson("/api/entities/{$entityB->ulid}/catalog/{$foreignItem->ulid}", [
                'name' => 'Diubah Paksa',
            ]);
        $destroyForeign = $this->actingAs($ownerA, 'api')
            ->deleteJson("/api/entities/{$entityB->ulid}/catalog/{$foreignItem->ulid}");

        $this->assertContains($updateForeign->status(), [403, 404]);
        $this->assertContains($destroyForeign->status(), [403, 404]);
        $this->assertSame('Milik Entitas B', $foreignItem->fresh()->name);
        $this->assertNotNull(EntityCatalogItem::find($foreignItem->id));

        // Pembanding: owner A tetap bisa update/destroy item miliknya sendiri.
        $ownItem = $this->createItem($entityA, ['name' => 'Milik A']);
        $updateOwn = $this->actingAs($ownerA, 'api')
            ->putJson("/api/entities/{$entityA->ulid}/catalog/{$ownItem->ulid}", [
                'name' => 'Diubah A',
            ]);
        $updateOwn->assertOk();
    }
}
