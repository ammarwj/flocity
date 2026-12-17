<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityArticle;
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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Test penjaga temuan audit keamanan 2026-12-11 atas Phase 4 Tahap 2
 * (katalog) dan Tahap 3 (artikel). Satu test per temuan, semuanya
 * PEMBANDING: dua subjek yang beda tepat satu variabel. Test satu
 * subjek akan hijau walau gerbangnya tidak pernah dieksekusi
 * (CLAUDE.md "Testing").
 *
 * Temuan yang dijaga di sini:
 *   1. `before()` platform di `EntityCatalogItemPolicy`/
 *      `EntityArticlePolicy` → staf platform mengarang & menerbitkan
 *      konten di entitas orang lain.
 *   2. `reorder` menerima array tanpa batas ukuran dan tanpa keunikan.
 *   3. `description` katalog tanpa batas panjang, dan ia ikut di
 *      response `/api/directory` yang anonim.
 *   4. `cta.url` menerima `file://`/`data://`/`view-source://`, dan
 *      MENOLAK `tel:` sehingga `type = call` tidak pernah bisa disimpan.
 *   5. Nol rate limit di seluruh endpoint tulis katalog/artikel dan di
 *      dua endpoint artikel publik.
 *   6. Hapus item katalog meninggalkan objek R2 yang tetap bisa diunduh.
 */
class Phase4CatalogArticleSecurityTest extends TestCase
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
    private function givePlan(Entity $entity, array $booleans, array $limits): void
    {
        $plan = Plan::factory()->create(['slug' => 'probe-'.Str::random(8)]);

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
    private function ownerWithEntity(int $catalogMax = 300, int $articlesMax = 300): array
    {
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);

        foreach (['entity.catalog.manage', 'entity.articles.manage', 'entity.articles.publish'] as $slug) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $role->id,
                'role_scope' => 'entity',
                'permission_id' => $this->permission($slug)->id,
                'created_at' => now(),
            ]);
        }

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
            'name' => 'Entitas Audit '.Str::random(5),
            'primary_category_id' => $category->id,
            'status' => 'published',
            'published_at' => now(),
            'created_by' => $user->id,
        ]);

        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        $this->givePlan(
            $entity,
            ['catalog' => true, 'articles' => true],
            ['catalog_max_items' => $catalogMax, 'articles_max' => $articlesMax],
        );

        return [$user, $entity];
    }

    /**
     * Staf platform dengan `entities.manage` — izin yang `before()`
     * lama baca. Super admin mendapat SELURUH permission platform dari
     * lantai role-nya (`PermissionSeeder`), jadi ini pembanding yang
     * paling kuat: akun platform paling berwenang yang ada.
     */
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

    private function makeArticle(Entity $entity, User $actor): EntityArticle
    {
        $article = new EntityArticle;
        $article->forceFill([
            'entity_id' => $entity->id,
            'title' => 'Artikel '.Str::random(5),
            'body' => '<p>isi</p>',
            'slug' => 'a-'.Str::lower(Str::random(10)),
            'created_by' => $actor->id,
        ])->save();

        return $article;
    }

    // ------------------------------------------------------------------
    // 1. Dua sumbu role: staf platform BUKAN pengelola entitas
    // ------------------------------------------------------------------

    public function test_platform_super_admin_cannot_write_catalog_of_an_entity_it_does_not_belong_to(): void
    {
        $super = $this->platformSuperAdmin();
        [$owner, $entity] = $this->ownerWithEntity();

        $asSuper = $this->actingAs($super, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product',
            'name' => 'Disisipkan Staf Platform',
        ]);

        // Pembanding: owner entitas yang sama, payload yang sama.
        $asOwner = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product',
            'name' => 'Ditulis Pemilik',
        ]);

        $asSuper->assertForbidden();
        $asOwner->assertStatus(201);

        $this->assertDatabaseMissing('entity_catalog_items', ['name' => 'Disisipkan Staf Platform']);
        $this->assertDatabaseHas('entity_catalog_items', ['name' => 'Ditulis Pemilik']);
    }

    public function test_platform_super_admin_cannot_read_raw_catalog_or_draft_articles_of_a_foreign_entity(): void
    {
        $super = $this->platformSuperAdmin();
        [$owner, $entity] = $this->ownerWithEntity();
        $entity->entityCatalogItems()->create(['type' => 'product', 'name' => 'Rahasia Dapur']);
        $this->makeArticle($entity, $owner);

        $catalogAsSuper = $this->actingAs($super, 'api')->getJson("/api/entities/{$entity->ulid}/catalog");
        $articlesAsSuper = $this->actingAs($super, 'api')->getJson("/api/entities/{$entity->ulid}/articles");

        // Pembanding: owner melihat keduanya penuh, endpoint yang sama.
        $catalogAsOwner = $this->actingAs($owner, 'api')->getJson("/api/entities/{$entity->ulid}/catalog");
        $articlesAsOwner = $this->actingAs($owner, 'api')->getJson("/api/entities/{$entity->ulid}/articles");

        $catalogAsSuper->assertForbidden();
        $articlesAsSuper->assertForbidden();
        $catalogAsOwner->assertOk()->assertJsonCount(1, 'data');
        $articlesAsOwner->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_platform_super_admin_cannot_publish_or_unpublish_an_article_of_a_foreign_entity(): void
    {
        $super = $this->platformSuperAdmin();
        [$owner, $entity] = $this->ownerWithEntity();
        $article = $this->makeArticle($entity, $owner);

        $publishAsSuper = $this->actingAs($super, 'api')
            ->postJson("/api/entities/{$entity->ulid}/articles/{$article->ulid}/publish");

        $publishAsSuper->assertForbidden();
        $this->assertSame('draft', $article->fresh()->status);

        // Pembanding: owner menerbitkan artikel yang SAMA, lalu super
        // admin tetap tidak bisa membatalkannya.
        $publishAsOwner = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/articles/{$article->ulid}/publish");
        $publishAsOwner->assertOk();
        $this->assertSame('published', $article->fresh()->status);

        $unpublishAsSuper = $this->actingAs($super, 'api')
            ->postJson("/api/entities/{$entity->ulid}/articles/{$article->ulid}/unpublish");
        $unpublishAsSuper->assertForbidden();
        $this->assertSame('published', $article->fresh()->status);
    }

    public function test_platform_super_admin_cannot_write_articles_of_a_foreign_entity(): void
    {
        $super = $this->platformSuperAdmin();
        [$owner, $entity] = $this->ownerWithEntity();

        $asSuper = $this->actingAs($super, 'api')->postJson("/api/entities/{$entity->ulid}/articles", [
            'title' => 'Ditulis Staf Platform',
            'body' => '<p>x</p>',
        ]);
        $asOwner = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/articles", [
            'title' => 'Ditulis Pemilik',
            'body' => '<p>x</p>',
        ]);

        $asSuper->assertForbidden();
        $asOwner->assertStatus(201);
        $this->assertDatabaseMissing('entity_articles', ['title' => 'Ditulis Staf Platform']);
    }

    // ------------------------------------------------------------------
    // 1b. gerbang yang bisa dikosongkan tanpa satu test merah
    // ------------------------------------------------------------------

    /**
     * Temuan sabotase 2026-12-11: `EntityCatalogController::resolveItem()`
     * bisa kehilangan `where('entity_id', $entity->id)` dan 471 test
     * tetap hijau — `EntityCatalogItemPolicy` menyelamatkannya karena ia
     * memeriksa izin atas `$item->entity`, bukan atas entitas di route.
     * Yang dipin di sini adalah penyaringnya sendiri: item entitas lain
     * yang ULID-nya ditempel di path entitas SENDIRI harus 404 ("tidak
     * ada item itu di entitas ini"), bukan 403 dan bukan 200.
     *
     * Kenapa 404 persis dan bukan "403 atau 404": satu akun yang
     * mengelola DUA entitas punya izin katalog di keduanya, jadi
     * Policy meloloskannya — tanpa penyaring `entity_id` ia akan
     * mengubah item entitas lain miliknya lewat path yang salah, dan
     * tidak ada 403 yang menahannya.
     */
    public function test_item_ulid_of_another_entity_is_404_under_its_own_entity_path(): void
    {
        [$owner, $entityA] = $this->ownerWithEntity();

        // Entitas KEDUA di akun yang sama: Policy meloloskan keduanya,
        // jadi hanya penyaring `entity_id` yang bisa menolak.
        $entityB = Entity::create([
            'ulid' => (string) Str::ulid(),
            'slug' => 'ent-'.Str::random(8),
            'name' => 'Entitas Kedua Akun Sama',
            'primary_category_id' => $entityA->primary_category_id,
            'status' => 'published',
            'published_at' => now(),
            'created_by' => $owner->id,
        ]);
        EntityMember::create([
            'entity_id' => $entityB->id,
            'user_id' => $owner->id,
            'entity_role_id' => EntityRole::where('slug', 'owner')->value('id'),
            'accepted_at' => now(),
        ]);
        $this->givePlan($entityB, ['catalog' => true], ['catalog_max_items' => 10]);

        $itemB = $entityB->entityCatalogItems()->create(['type' => 'product', 'name' => 'Milik B']);
        $itemA = $entityA->entityCatalogItems()->create(['type' => 'product', 'name' => 'Milik A']);

        $wrongPath = $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entityA->ulid}/catalog/{$itemB->ulid}", ['name' => 'Diubah Lewat Path Salah']);

        // Pembanding: item yang BENAR milik entitas di path itu → 200.
        $rightPath = $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entityA->ulid}/catalog/{$itemA->ulid}", ['name' => 'Diubah Sah']);

        $wrongPath->assertNotFound();
        $rightPath->assertOk();
        $this->assertSame('Milik B', $itemB->fresh()->name);
        $this->assertSame('Diubah Sah', $itemA->fresh()->name);
    }

    /**
     * Temuan sabotase 2026-12-11: sanitasi `body` HANYA diuji di jalur
     * `store`. Mencabut `Purify::config('articles')->clean()` dari jalur
     * `update` membuat 471 test tetap hijau — padahal "simpan draft
     * bersih lalu PUT payload" adalah urutan yang paling wajar bagi
     * penyerang yang sudah punya entitas sendiri.
     */
    public function test_article_body_is_sanitized_on_the_update_path_too(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $store = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/articles", [
            'title' => 'Bersih Dulu',
            'body' => '<p>aman</p>',
        ]);
        $store->assertStatus(201);
        $ulid = $store->json('data.id');

        $update = $this->actingAs($owner, 'api')->putJson("/api/entities/{$entity->ulid}/articles/{$ulid}", [
            'body' => '<p>halo</p><script>alert(1)</script>'
                .'<img src=x onerror="alert(2)">'
                .'<a href="javascript:alert(3)">klik</a>'
                .'<iframe src="https://evil.test"></iframe>',
        ]);
        $update->assertOk();

        $stored = (string) EntityArticle::where('entity_id', $entity->id)->value('body');

        $this->assertStringNotContainsString('<script', $stored);
        $this->assertStringNotContainsString('onerror', $stored);
        $this->assertStringNotContainsString('javascript:', $stored);
        $this->assertStringNotContainsString('<iframe', $stored);
        // Pembanding: isi yang sah tidak ikut terbuang.
        $this->assertStringContainsString('<p>halo</p>', $stored);
    }

    // ------------------------------------------------------------------
    // 2. reorder: batas ukuran + keunikan
    // ------------------------------------------------------------------

    public function test_reorder_rejects_an_oversized_items_array_but_accepts_one_within_the_cap(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $items = [];
        for ($i = 0; $i < 201; $i++) {
            $items[] = $entity->entityCatalogItems()->create(['type' => 'product', 'name' => 'I'.$i]);
        }

        $rows = [];
        foreach ($items as $index => $item) {
            $rows[] = ['item_ulid' => $item->ulid, 'sort_order' => $index];
        }

        $tooMany = $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entity->ulid}/catalog/reorder", ['items' => $rows]);

        // Pembanding: daftar yang sama dikurangi satu baris → lolos.
        $withinCap = $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entity->ulid}/catalog/reorder", ['items' => array_slice($rows, 0, 200)]);

        $tooMany->assertStatus(422)->assertJsonValidationErrors('items');
        $withinCap->assertNoContent();
    }

    public function test_reorder_rejects_the_same_item_repeated_but_accepts_distinct_items(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $a = $entity->entityCatalogItems()->create(['type' => 'product', 'name' => 'A']);
        $b = $entity->entityCatalogItems()->create(['type' => 'product', 'name' => 'B']);

        $repeated = $this->actingAs($owner, 'api')->putJson("/api/entities/{$entity->ulid}/catalog/reorder", [
            'items' => [
                ['item_ulid' => $a->ulid, 'sort_order' => 0],
                ['item_ulid' => $a->ulid, 'sort_order' => 1],
            ],
        ]);

        $distinct = $this->actingAs($owner, 'api')->putJson("/api/entities/{$entity->ulid}/catalog/reorder", [
            'items' => [
                ['item_ulid' => $a->ulid, 'sort_order' => 0],
                ['item_ulid' => $b->ulid, 'sort_order' => 1],
            ],
        ]);

        $repeated->assertStatus(422);
        $distinct->assertNoContent();
        $this->assertSame(1, $b->fresh()->sort_order);
    }

    // ------------------------------------------------------------------
    // 3. description: batas panjang, dan ia memang ikut ke jalur anonim
    // ------------------------------------------------------------------

    public function test_catalog_description_over_the_cap_is_rejected_but_at_the_cap_is_accepted(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $over = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product',
            'name' => 'Terlalu Panjang',
            'description' => str_repeat('A', 5001),
        ]);
        $atCap = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product',
            'name' => 'Masih Boleh',
            'description' => str_repeat('A', 5000),
        ]);

        $over->assertStatus(422)->assertJsonValidationErrors('description');
        $atCap->assertStatus(201);
    }

    public function test_catalog_description_cap_also_applies_to_the_update_path(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $item = $entity->entityCatalogItems()->create(['type' => 'product', 'name' => 'A', 'description' => 'pendek']);

        $over = $this->actingAs($owner, 'api')->putJson("/api/entities/{$entity->ulid}/catalog/{$item->ulid}", [
            'description' => str_repeat('A', 5001),
        ]);
        $atCap = $this->actingAs($owner, 'api')->putJson("/api/entities/{$entity->ulid}/catalog/{$item->ulid}", [
            'description' => str_repeat('A', 5000),
        ]);

        $over->assertStatus(422);
        $atCap->assertOk();
        $this->assertSame(5000, strlen((string) $item->fresh()->description));
    }

    /**
     * Kenapa batas itu penting: `description` dikembalikan MENTAH ke
     * pemanggil anonim `/api/directory`, bukan hanya di halaman profil.
     * Satu entitas yang menyimpan deskripsi raksasa memperbesar
     * response publik untuk semua orang.
     */
    public function test_anonymous_directory_listing_includes_catalog_descriptions(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product',
            'name' => 'Terlihat Publik',
            'description' => 'deskripsi-yang-ikut-ke-direktori',
        ])->assertStatus(201);

        $this->getJson('/api/directory?q='.urlencode($entity->name))
            ->assertOk()
            ->assertJsonFragment(['description' => 'deskripsi-yang-ikut-ke-direktori']);
    }

    // ------------------------------------------------------------------
    // 4. cta.url: whitelist skema
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{0: string, 1: string, 2: int}>
     */
    public static function ctaUrlProvider(): array
    {
        return [
            'file:// ditolak' => ['link', 'file://etc/passwd', 422],
            'data:// ditolak' => ['link', 'data://text/html;base64,PHNjcmlwdD4=', 422],
            'view-source:// ditolak' => ['link', 'view-source://evil.test', 422],
            'blob:// ditolak' => ['link', 'blob://x', 422],
            'javascript: ditolak' => ['link', 'javascript:alert(1)', 422],
            'https:// diterima' => ['link', 'https://wa.me/628123456789', 201],
            'http:// diterima' => ['link', 'http://contoh.test/produk', 201],
            'tel: diterima untuk type call' => ['call', 'tel:+628123456789', 201],
            'https:// ditolak untuk type call' => ['call', 'https://contoh.test', 422],
            'tel: ditolak untuk type link' => ['link', 'tel:+628123456789', 422],
        ];
    }

    #[DataProvider('ctaUrlProvider')]
    public function test_cta_url_scheme_is_whitelisted_on_store(string $type, string $url, int $expected): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/catalog", [
            'type' => 'product',
            'name' => 'CTA '.Str::random(5),
            'cta' => ['label' => 'Pesan', 'url' => $url, 'type' => $type],
        ])->assertStatus($expected);
    }

    #[DataProvider('ctaUrlProvider')]
    public function test_cta_url_scheme_is_whitelisted_on_update_too(string $type, string $url, int $expected): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $item = $entity->entityCatalogItems()->create(['type' => 'product', 'name' => 'A']);

        $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entity->ulid}/catalog/{$item->ulid}", [
                'cta' => ['label' => 'Pesan', 'url' => $url, 'type' => $type],
            ])
            ->assertStatus($expected === 201 ? 200 : $expected);
    }

    // ------------------------------------------------------------------
    // 5. rate limit bernama, per akun / per IP
    // ------------------------------------------------------------------

    public function test_catalog_writes_are_rate_limited_per_account_not_globally(): void
    {
        [$ownerA, $entityA] = $this->ownerWithEntity();
        [$ownerB, $entityB] = $this->ownerWithEntity();
        $itemA = $entityA->entityCatalogItems()->create(['type' => 'product', 'name' => 'A']);
        $itemB = $entityB->entityCatalogItems()->create(['type' => 'product', 'name' => 'B']);

        $last = 200;
        for ($i = 0; $i < 61; $i++) {
            $last = $this->actingAs($ownerA, 'api')
                ->putJson("/api/entities/{$entityA->ulid}/catalog/{$itemA->ulid}", ['name' => 'N'.$i])
                ->status();
        }

        $this->assertSame(429, $last, 'Endpoint tulis katalog harus punya rate limit.');

        // Pembanding yang membuktikan bucket-nya BUKAN global: akun lain
        // tetap bisa menulis sesudah akun pertama kena 429.
        $this->actingAs($ownerB, 'api')
            ->putJson("/api/entities/{$entityB->ulid}/catalog/{$itemB->ulid}", ['name' => 'Boleh'])
            ->assertOk();
    }

    public function test_article_publish_is_rate_limited_per_account(): void
    {
        [$ownerA, $entityA] = $this->ownerWithEntity();
        [$ownerB, $entityB] = $this->ownerWithEntity();
        $articleA = $this->makeArticle($entityA, $ownerA);
        $articleB = $this->makeArticle($entityB, $ownerB);

        $last = 200;
        for ($i = 0; $i < 61; $i++) {
            $last = $this->actingAs($ownerA, 'api')
                ->postJson("/api/entities/{$entityA->ulid}/articles/{$articleA->ulid}/publish")
                ->status();
        }

        $this->assertSame(429, $last);

        $this->actingAs($ownerB, 'api')
            ->postJson("/api/entities/{$entityB->ulid}/articles/{$articleB->ulid}/publish")
            ->assertOk();
    }

    public function test_public_article_endpoints_are_rate_limited_per_ip(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $article = $this->makeArticle($entity, $owner);
        $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/articles/{$article->ulid}/publish")
            ->assertOk();
        $slug = $article->fresh()->slug;

        $last = 200;
        for ($i = 0; $i < 61; $i++) {
            $last = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
                ->getJson("/api/entities/{$entity->slug}/public/articles")
                ->status();
        }

        $this->assertSame(429, $last, 'Daftar artikel publik harus punya rate limit bernama.');

        // Pembanding: IP lain tidak ikut terkunci (bucket per IP, bukan
        // satu bucket untuk seluruh pengunjung — pelajaran Phase 3).
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->getJson("/api/entities/{$entity->slug}/public/articles")
            ->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->getJson("/api/entities/{$entity->slug}/public/articles/{$slug}")
            ->assertOk();
    }

    public function test_every_new_catalog_and_article_route_uses_a_named_limiter(): void
    {
        $unnamed = [];

        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_contains($uri, 'catalog') && ! str_contains($uri, 'articles')) {
                continue;
            }

            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware) || ! str_starts_with($middleware, 'throttle:')) {
                    continue;
                }

                // `throttle:60,1` literal — bucket per IP yang dibagi
                // seluruh route tak bernama (temuan Phase 3).
                if (preg_match('/^throttle:\d+(,\d+)?$/', $middleware) === 1) {
                    $unnamed[] = $route->methods()[0].' '.$uri.' → '.$middleware;
                }
            }
        }

        $this->assertSame([], $unnamed, 'Throttle tak bernama di route katalog/artikel.');
    }

    // ------------------------------------------------------------------
    // 5b. route publik tidak menelan route dashboard
    // ------------------------------------------------------------------

    /**
     * Daftar artikel dashboard DAN daftar artikel publik harus
     * dua-duanya hidup. Sebelum audit 2026-12-11 route publik
     * `GET /entities/{slug}/articles` terdaftar lebih dulu dan menelan
     * `GET /entities/{ulid}/articles` — jadi gate dashboard-nya kode
     * mati dan satu-satunya test IDOR-nya hijau karena 404 yang salah.
     */
    public function test_dashboard_article_list_and_public_article_list_are_both_reachable(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $article = $this->makeArticle($entity, $owner);

        $dashboard = $this->actingAs($owner, 'api')->getJson("/api/entities/{$entity->ulid}/articles");
        $dashboard->assertOk()->assertJsonCount(1, 'data');
        // Bentuk dashboard memang membawa `status` (draft) — buktinya
        // controller yang menjawab adalah EntityArticleController, bukan
        // PublicArticleController.
        $dashboard->assertJsonPath('data.0.status', 'draft');

        $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/articles/{$article->ulid}/publish")
            ->assertOk();

        $this->getJson("/api/entities/{$entity->slug}/public/articles")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('data.0.status');
    }

    /**
     * Pembanding terpisah dari test di atas, SENGAJA di test sendiri:
     * `actingAs()` bertahan sepanjang satu test, jadi "anonim tidak
     * boleh memakai bentuk dashboard" tidak bisa dibuktikan di test
     * yang sudah pernah memanggil `actingAs()`.
     */
    public function test_dashboard_article_list_requires_a_token_while_the_public_one_does_not(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        // Diterbitkan lewat model, BUKAN lewat endpoint: satu panggilan
        // `actingAs()` saja membuat sisa test ini tidak lagi anonim.
        $this->makeArticle($entity, $owner)
            ->forceFill(['status' => 'published', 'published_at' => now()])
            ->save();

        $anonymousDashboard = $this->getJson("/api/entities/{$entity->ulid}/articles");
        $anonymousPublic = $this->getJson("/api/entities/{$entity->slug}/public/articles");

        $anonymousDashboard->assertUnauthorized();
        $anonymousPublic->assertOk()->assertJsonCount(1, 'data');
    }

    // ------------------------------------------------------------------
    // 6. hapus item katalog membuang objeknya dari R2
    // ------------------------------------------------------------------

    public function test_deleting_a_catalog_item_removes_its_r2_object(): void
    {
        Storage::fake('r2');

        [$owner, $entity] = $this->ownerWithEntity();
        $item = $entity->entityCatalogItems()->create(['type' => 'product', 'name' => 'Bergambar']);

        $upload = $this->actingAs($owner, 'api')->post(
            "/api/entities/{$entity->ulid}/catalog/{$item->ulid}/image",
            ['file' => UploadedFile::fake()->image('foto.png', 400, 300)],
            ['Accept' => 'application/json'],
        );
        $upload->assertStatus(201);

        $mediaFile = MediaFile::latest('id')->firstOrFail();
        Storage::disk('r2')->assertExists($mediaFile->path);

        $this->actingAs($owner, 'api')
            ->deleteJson("/api/entities/{$entity->ulid}/catalog/{$item->ulid}")
            ->assertNoContent();

        Storage::disk('r2')->assertMissing($mediaFile->path);
        $this->assertDatabaseMissing('media_files', ['id' => $mediaFile->id]);
    }

    /**
     * Pembanding langsung dari test di atas: MENGGANTI gambar juga
     * membuang objek lama (perilaku yang sudah ada sebelum audit) —
     * assert "hapus item membuang objek" saja akan hijau walau jalur
     * ganti gambar bocor, dan sebaliknya.
     */
    public function test_replacing_a_catalog_image_removes_the_previous_r2_object(): void
    {
        Storage::fake('r2');

        [$owner, $entity] = $this->ownerWithEntity();
        $item = $entity->entityCatalogItems()->create(['type' => 'product', 'name' => 'Bergambar']);

        $this->actingAs($owner, 'api')->post(
            "/api/entities/{$entity->ulid}/catalog/{$item->ulid}/image",
            ['file' => UploadedFile::fake()->image('satu.png', 400, 300)],
            ['Accept' => 'application/json'],
        )->assertStatus(201);
        $first = MediaFile::latest('id')->firstOrFail()->path;

        $this->actingAs($owner, 'api')->post(
            "/api/entities/{$entity->ulid}/catalog/{$item->ulid}/image",
            ['file' => UploadedFile::fake()->image('dua.png', 400, 300)],
            ['Accept' => 'application/json'],
        )->assertStatus(201);
        $second = MediaFile::latest('id')->firstOrFail()->path;

        $this->assertNotSame($first, $second);
        Storage::disk('r2')->assertMissing($first);
        Storage::disk('r2')->assertExists($second);
    }
}
