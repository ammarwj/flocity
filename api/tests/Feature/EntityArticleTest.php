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
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Test pembanding Phase 4 Tahap 3 — artikel & publikasi
 * (docs/phase4-progress.md "Tahap 3"). Mengikuti pola pembanding yang
 * sudah terbukti di `EntityCatalogTest` (Tahap 2): setiap invarian
 * diuji dengan DUA subjek yang beda tepat satu variabel.
 */
class EntityArticleTest extends TestCase
{
    use RefreshDatabase;

    private function permission(string $slug): Permission
    {
        return Permission::firstOrCreate(
            ['slug' => $slug],
            ['scope' => 'entity', 'description' => $slug]
        );
    }

    private function articlesFeature(): Feature
    {
        return Feature::firstOrCreate(
            ['key' => 'articles'],
            ['name' => 'Artikel dan publikasi', 'type' => 'boolean', 'unit' => null]
        );
    }

    private function articlesMaxFeature(): Feature
    {
        return Feature::firstOrCreate(
            ['key' => 'articles_max'],
            ['name' => 'Jumlah artikel', 'type' => 'limit', 'unit' => 'artikel']
        );
    }

    private function givePlan(Entity $entity, bool $articlesEnabled, int $maxArticles): void
    {
        $plan = Plan::factory()->create(['slug' => 'probe-'.Str::random(8)]);
        $plan->features()->attach($this->articlesFeature()->id, ['value' => 0, 'enabled' => $articlesEnabled]);
        $plan->features()->attach($this->articlesMaxFeature()->id, ['value' => $maxArticles, 'enabled' => true]);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);
    }

    /**
     * @return array{0: User, 1: Entity}
     */
    private function ownerWithEntity(bool $articlesEnabled = true, int $maxArticles = 10, string $status = 'published'): array
    {
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);

        DB::table('role_permissions')->insertOrIgnore([
            ['role_id' => $role->id, 'role_scope' => 'entity', 'permission_id' => $this->permission('entity.articles.manage')->id, 'created_at' => now()],
            ['role_id' => $role->id, 'role_scope' => 'entity', 'permission_id' => $this->permission('entity.articles.publish')->id, 'created_at' => now()],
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
            'name' => 'Entitas Artikel '.Str::random(5),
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

        $this->givePlan($entity, $articlesEnabled, $maxArticles);

        return [$user, $entity];
    }

    private function addOperator(Entity $entity, array $permissionSlugs = []): User
    {
        $roleSlug = 'operator-'.Str::random(8);
        $role = EntityRole::firstOrCreate(['slug' => $roleSlug], ['name' => $roleSlug]);

        foreach ($permissionSlugs as $slug) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $role->id,
                'role_scope' => 'entity',
                'permission_id' => $this->permission($slug)->id,
                'created_at' => now(),
            ]);
        }

        $user = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        return $user;
    }

    /**
     * `forceCreate()`: `entity_id`/`slug`/`created_by` SENGAJA bukan
     * fillable di model (§0.4) — helper TEST ini mengisinya langsung
     * untuk menyiapkan data, beda dari `EntityArticleController` yang
     * TIDAK PERNAH memakai forceFill/forceCreate untuk kolom itu dari
     * payload klien.
     */
    private function createArticleDirect(Entity $entity, array $overrides = []): EntityArticle
    {
        return EntityArticle::forceCreate(array_merge([
            'entity_id' => $entity->id,
            'slug' => 'artikel-'.Str::random(8),
            'title' => 'Artikel '.Str::random(5),
            'body' => '<p>Isi.</p>',
            'created_by' => $entity->creator?->id ?? User::factory()->create()->id,
        ], $overrides));
    }

    // --- Gate paket: boolean -------------------------------------------------

    public function test_plan_without_articles_feature_is_forbidden_but_with_feature_allowed(): void
    {
        [$ownerWithout, $entityWithout] = $this->ownerWithEntity(articlesEnabled: false);
        [$ownerWith, $entityWith] = $this->ownerWithEntity(articlesEnabled: true);

        $denied = $this->actingAs($ownerWithout, 'api')
            ->postJson("/api/entities/{$entityWithout->ulid}/articles", [
                'title' => 'Cerita Kami', 'body' => '<p>Isi.</p>',
            ]);
        $allowed = $this->actingAs($ownerWith, 'api')
            ->postJson("/api/entities/{$entityWith->ulid}/articles", [
                'title' => 'Cerita Kami', 'body' => '<p>Isi.</p>',
            ]);

        $denied->assertStatus(403);
        $this->assertSame('articles', $denied->json('feature'));
        $allowed->assertStatus(201);
    }

    // --- Gate paket: limit, dihitung dari SELURUH artikel (draft+published) --

    public function test_articles_max_limit_enforced_article_by_article_counting_drafts_too(): void
    {
        [$owner, $entity] = $this->ownerWithEntity(maxArticles: 2);

        $first = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/articles", ['title' => 'Satu', 'body' => '<p>a</p>']);
        $second = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/articles", ['title' => 'Dua', 'body' => '<p>b</p>']);
        $third = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/articles", ['title' => 'Tiga', 'body' => '<p>c</p>']);

        $first->assertStatus(201);
        $second->assertStatus(201);
        $third->assertStatus(403);
        $this->assertSame('articles_max', $third->json('feature'));
        $this->assertSame(2, $third->json('limit'));
        $this->assertSame(2, EntityArticle::where('entity_id', $entity->id)->count());
    }

    /**
     * Dua entitas dalam SATU akun, paket beda — batas diambil dari
     * entitasnya sendiri, bukan dari akun (CLAUDE.md invarian
     * "langganan milik entitas, bukan akun").
     */
    public function test_two_entities_in_one_account_have_independent_article_limits(): void
    {
        $user = User::factory()->create();
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id, 'role_scope' => 'entity',
            'permission_id' => $this->permission('entity.articles.manage')->id, 'created_at' => now(),
        ]);
        $category = Category::create(['slug' => 'kat-'.Str::random(8), 'name' => 'K', 'sort_order' => 0, 'is_active' => true]);

        $smallEntity = Entity::create([
            'ulid' => (string) Str::ulid(), 'slug' => 'kecil-'.Str::random(6), 'name' => 'Kecil',
            'primary_category_id' => $category->id, 'status' => 'published', 'published_at' => now(), 'created_by' => $user->id,
        ]);
        $bigEntity = Entity::create([
            'ulid' => (string) Str::ulid(), 'slug' => 'besar-'.Str::random(6), 'name' => 'Besar',
            'primary_category_id' => $category->id, 'status' => 'published', 'published_at' => now(), 'created_by' => $user->id,
        ]);

        foreach ([$smallEntity, $bigEntity] as $e) {
            EntityMember::create(['entity_id' => $e->id, 'user_id' => $user->id, 'entity_role_id' => $role->id, 'accepted_at' => now()]);
        }

        $this->givePlan($smallEntity, true, 1);
        $this->givePlan($bigEntity, true, 5);

        $smallSecond = $this->actingAs($user, 'api')->postJson("/api/entities/{$smallEntity->ulid}/articles", ['title' => 'A', 'body' => '<p>a</p>']);
        $this->assertSame(201, $smallSecond->status());
        $smallThird = $this->actingAs($user, 'api')->postJson("/api/entities/{$smallEntity->ulid}/articles", ['title' => 'B', 'body' => '<p>b</p>']);
        $smallThird->assertStatus(403); // limit 1 sudah terpakai.

        $bigResponse = $this->actingAs($user, 'api')->postJson("/api/entities/{$bigEntity->ulid}/articles", ['title' => 'C', 'body' => '<p>c</p>']);
        $this->assertSame(201, $bigResponse->status(), 'Entitas lain dalam akun yang sama seharusnya punya limit sendiri.');
    }

    // --- Wewenang: manage vs publish, dua wewenang terpisah ------------------

    public function test_manage_permission_can_update_but_not_publish_and_vice_versa(): void
    {
        [, $entity] = $this->ownerWithEntity();
        $article = $this->createArticleDirect($entity);

        $manager = $this->addOperator($entity, ['entity.articles.manage']);
        $publisher = $this->addOperator($entity, ['entity.articles.publish']);

        $managerUpdate = $this->actingAs($manager, 'api')->putJson("/api/entities/{$entity->ulid}/articles/{$article->ulid}", ['title' => 'Diubah Manager']);
        $managerPublish = $this->actingAs($manager, 'api')->postJson("/api/entities/{$entity->ulid}/articles/{$article->ulid}/publish");

        $managerUpdate->assertOk();
        $managerPublish->assertStatus(403);

        $publisherUpdate = $this->actingAs($publisher, 'api')->putJson("/api/entities/{$entity->ulid}/articles/{$article->ulid}", ['title' => 'Dicoba Publisher']);
        $publisherPublish = $this->actingAs($publisher, 'api')->postJson("/api/entities/{$entity->ulid}/articles/{$article->ulid}/publish");

        $publisherUpdate->assertStatus(403);
        $publisherPublish->assertOk();
        $this->assertSame('published', $article->fresh()->status);
    }

    public function test_deny_override_blocks_publish_even_when_role_would_allow(): void
    {
        [, $entity] = $this->ownerWithEntity();
        $article = $this->createArticleDirect($entity);

        $operatorRole = EntityRole::firstOrCreate(['slug' => 'operator-deny-art'], ['name' => 'Operator Deny']);
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $operatorRole->id, 'role_scope' => 'entity',
            'permission_id' => $this->permission('entity.articles.publish')->id, 'created_at' => now(),
        ]);

        $deniedUser = User::factory()->create();
        $member = EntityMember::create([
            'entity_id' => $entity->id, 'user_id' => $deniedUser->id,
            'entity_role_id' => $operatorRole->id, 'accepted_at' => now(),
        ]);

        DB::table('entity_member_permissions')->insert([
            'entity_member_id' => $member->id,
            'permission_id' => $this->permission('entity.articles.publish')->id,
            'effect' => 'deny', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->actingAs($deniedUser, 'api')->postJson("/api/entities/{$entity->ulid}/articles/{$article->ulid}/publish");

        $response->assertStatus(403);
        $this->assertSame('draft', $article->fresh()->status);
    }

    // --- PUT dengan status/published_at menumpang di payload -----------------

    public function test_update_payload_cannot_smuggle_publish(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $article = $this->createArticleDirect($entity);

        $response = $this->actingAs($owner, 'api')->putJson("/api/entities/{$entity->ulid}/articles/{$article->ulid}", [
            'title' => 'Masih Draft',
            'status' => 'published',
            'published_at' => now()->toIso8601String(),
        ]);

        $response->assertOk();
        $this->assertSame('draft', $article->fresh()->status);
        $this->assertNull($article->fresh()->published_at);
    }

    // --- Isolasi antarentitas -------------------------------------------------

    public function test_account_cannot_write_articles_of_another_accounts_entity(): void
    {
        [, $entityB] = $this->ownerWithEntity();
        [$ownerA, $entityA] = $this->ownerWithEntity();

        $toOwn = $this->actingAs($ownerA, 'api')->postJson("/api/entities/{$entityA->ulid}/articles", ['title' => 'Milik Sendiri', 'body' => '<p>a</p>']);
        $toForeign = $this->actingAs($ownerA, 'api')->postJson("/api/entities/{$entityB->ulid}/articles", ['title' => 'Nyelonong', 'body' => '<p>a</p>']);

        $toOwn->assertStatus(201);
        $this->assertContains($toForeign->status(), [403, 404]);
    }

    public function test_account_cannot_read_draft_article_submissions_list_of_another_entity_via_dashboard(): void
    {
        [$ownerB, $entityB] = $this->ownerWithEntity();
        [$ownerA] = $this->ownerWithEntity();
        $this->createArticleDirect($entityB);

        $response = $this->actingAs($ownerA, 'api')->getJson("/api/entities/{$entityB->ulid}/articles");

        /*
         * 403 PERSIS, bukan "403 atau 404" (audit keamanan 2026-12-11).
         * Dengan `assertContains([403, 404])` test ini hijau sepanjang
         * Tahap 3 karena alasan yang SALAH: route publik
         * `GET /entities/{slug}/articles` terdaftar lebih dulu dan
         * menelan bentuk `{ulid}`, jadi yang membalas adalah 404 "profil
         * tidak ditemukan" dan `EntityArticlePolicy::viewAny()` tidak
         * pernah dieksekusi untuk SIAPA PUN.
         */
        $response->assertForbidden();

        // Pembanding yang membuat 404 tidak bisa lagi lolos sebagai
        // "aman": pemilik entitas yang sama, endpoint yang sama, 200.
        $this->actingAs($ownerB, 'api')
            ->getJson("/api/entities/{$entityB->ulid}/articles")
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    // --- Sitemap ---------------------------------------------------------------

    public function test_sitemap_lists_exactly_the_articles_an_anonymous_visitor_can_open(): void
    {
        [, $big] = $this->ownerWithEntity(maxArticles: 5);
        [, $small] = $this->ownerWithEntity(maxArticles: 1);
        [, $hidden] = $this->ownerWithEntity(status: 'draft');

        $live = fn (Entity $e, int $daysAgo) => $this->createArticleDirect($e, ['status' => 'published', 'published_at' => now()->subDays($daysAgo)]);
        $all = [
            [$big, $live($big, 1)], [$big, $live($big, 2)], [$big, $this->createArticleDirect($big)],
            [$small, $live($small, 1)], [$small, $live($small, 2)],
            [$hidden, $live($hidden, 1)],
        ];

        $response = $this->getJson('/api/sitemap/articles')->assertOk();
        $listed = collect($response->json('data'))->map(fn ($row) => $row['entity_slug'].'/'.$row['slug'])->sort()->values()->all();

        // Pembandingnya endpoint detail, bukan daftar yang diketik.
        $openable = collect($all)
            ->filter(fn ($pair) => $this->getJson("/api/entities/{$pair[0]->slug}/public/articles/{$pair[1]->slug}")->status() === 200)
            ->map(fn ($pair) => $pair[0]->slug.'/'.$pair[1]->slug)->sort()->values()->all();

        $this->assertCount(3, $openable, 'Dua dari paket besar, satu dari paket kecil; draft dan entitas draft tidak.');
        $this->assertSame($openable, $listed);

        foreach ($response->json('data') as $row) {
            $this->assertSame(['category_slug', 'entity_slug', 'slug', 'published_at'], array_keys($row));
        }
    }

    public function test_sitemap_pages_count_entities_so_requests_do_not_grow_one_per_entity(): void
    {
        [, $first] = $this->ownerWithEntity();
        [, $second] = $this->ownerWithEntity();
        $this->ownerWithEntity(); // tanpa artikel: tidak memakan halaman
        foreach ([$first, $first, $second] as $entity) {
            $this->createArticleDirect($entity, ['status' => 'published', 'published_at' => now()]);
        }

        $this->getJson('/api/sitemap/articles')->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('meta.last_page', 1);
        $this->getJson('/api/sitemap/articles?page=2')->assertOk()->assertJsonCount(0, 'data');
    }

    // --- Draft vs published, anonim -------------------------------------------

    public function test_draft_article_is_404_to_anonymous_but_published_is_200(): void
    {
        [, $entity] = $this->ownerWithEntity();
        $draft = $this->createArticleDirect($entity);
        $published = $this->createArticleDirect($entity, ['status' => 'published', 'published_at' => now()]);

        $draftResponse = $this->getJson("/api/entities/{$entity->slug}/public/articles/{$draft->slug}");
        $publishedResponse = $this->getJson("/api/entities/{$entity->slug}/public/articles/{$published->slug}");

        $draftResponse->assertStatus(404);
        $publishedResponse->assertOk();
        $this->assertSame($published->slug, $publishedResponse->json('data.slug'));

        // Draft juga tidak muncul di daftar publik.
        $list = $this->getJson("/api/entities/{$entity->slug}/public/articles")->assertOk();
        $slugs = array_column($list->json('data'), 'slug');
        $this->assertNotContains($draft->slug, $slugs);
        $this->assertContains($published->slug, $slugs);
    }

    /**
     * Pola bug yang sama dengan kiriman formulir: flag constructor
     * ditimpa kunci koleksi, sehingga `body` ikut di baris indeks 1+.
     */
    public function test_public_list_never_carries_body_on_any_row_while_single_article_does(): void
    {
        [, $entity] = $this->ownerWithEntity();
        $slugs = [];
        foreach (['Satu', 'Dua', 'Tiga'] as $n) {
            $slugs[] = $this->createArticleDirect($entity, [
                'status' => 'published', 'published_at' => now(), 'body' => "<p>Isi penuh {$n}</p>",
            ])->slug;
        }

        $list = $this->getJson("/api/entities/{$entity->slug}/public/articles")->assertOk();

        $this->assertCount(3, $list->json('data'));
        foreach ($list->json('data') as $i => $row) {
            $this->assertArrayNotHasKey('body', $row, "baris indeks {$i} membawa body");
        }

        $single = $this->getJson("/api/entities/{$entity->slug}/public/articles/{$slugs[1]}")->assertOk();
        $this->assertStringContainsString('Isi penuh', $single->json('data.body'));
    }

    /**
     * Daftar publik dulu tidak pernah memuat `coverMedia`, jadi `cover`
     * hilang dari SETIAP baris walau tersimpan — pratinjau artikel di
     * profil tampil tanpa gambar. Pembanding: artikel bercover vs tanpa
     * cover di daftar yang sama, dan halaman tunggal sebagai rujukan.
     */
    public function test_public_list_carries_cover_for_articles_that_have_one(): void
    {
        [, $entity] = $this->ownerWithEntity();
        $media = MediaFile::create([
            'disk' => 'r2',
            'path' => 'entities/'.$entity->ulid.'/article/sampul.webp',
            'mime' => 'image/webp',
            'size_bytes' => 2048,
            'checksum' => uniqid(),
        ]);
        $withCover = $this->createArticleDirect($entity, [
            'status' => 'published', 'published_at' => now()->subDay(), 'cover_media_id' => $media->id,
        ]);
        $this->createArticleDirect($entity, ['status' => 'published', 'published_at' => now()]);

        $rows = collect($this->getJson("/api/entities/{$entity->slug}/public/articles")->assertOk()->json('data'))
            ->keyBy('slug');

        $this->assertStringEndsWith('sampul.webp', $rows[$withCover->slug]['cover']['url'] ?? '');
        $this->assertNull($rows->except($withCover->slug)->first()['cover'] ?? null);

        $this->getJson("/api/entities/{$entity->slug}/public/articles/{$withCover->slug}")
            ->assertOk()
            ->assertJsonPath('data.cover.url', $rows[$withCover->slug]['cover']['url']);
    }

    // --- Slug stabil sesudah judul diubah -------------------------------------

    public function test_slug_does_not_change_after_title_is_edited_post_publish(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $store = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/articles", [
            'title' => 'Judul Asli Salah Ketik', 'body' => '<p>a</p>',
        ])->assertStatus(201);

        $articleUlid = $store->json('data.id');
        $originalSlug = $store->json('data.slug');

        $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/articles/{$articleUlid}/publish")->assertOk();

        $beforeEdit = $this->getJson("/api/entities/{$entity->slug}/public/articles/{$originalSlug}")->assertOk();

        $this->actingAs($owner, 'api')->putJson("/api/entities/{$entity->ulid}/articles/{$articleUlid}", [
            'title' => 'Judul Baru yang Benar',
        ])->assertOk();

        $afterEdit = $this->getJson("/api/entities/{$entity->slug}/public/articles/{$originalSlug}")->assertOk();

        $this->assertSame($originalSlug, $afterEdit->json('data.slug'), 'Slug berubah sesudah judul diedit — tautan lama mati.');
        $this->assertSame('Judul Baru yang Benar', $afterEdit->json('data.title'));
        $this->assertSame($beforeEdit->json('data.slug'), $afterEdit->json('data.slug'));
    }

    // --- Downgrade menyembunyikan, tidak menghapus ----------------------------

    public function test_downgrade_hides_articles_from_public_list_but_keeps_rows_and_restores_on_upgrade(): void
    {
        $bigPlan = Plan::factory()->create(['slug' => 'big-art-'.Str::random(6)]);
        $bigPlan->features()->attach($this->articlesFeature()->id, ['value' => 0, 'enabled' => true]);
        $bigPlan->features()->attach($this->articlesMaxFeature()->id, ['value' => 30, 'enabled' => true]);

        $smallPlan = Plan::factory()->default()->create(['slug' => 'small-art-'.Str::random(6)]);
        $smallPlan->features()->attach($this->articlesFeature()->id, ['value' => 0, 'enabled' => true]);
        $smallPlan->features()->attach($this->articlesMaxFeature()->id, ['value' => 3, 'enabled' => true]);

        $entity = Entity::factory()->published()->create();

        $subscription = Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $bigPlan->id,
        ]);

        $articles = [];
        for ($i = 0; $i < 10; $i++) {
            $articles[] = $this->createArticleDirect($entity, [
                'status' => 'published',
                'published_at' => now()->subMinutes(10 - $i),
            ]);
        }

        $this->assertSame(10, EntityArticle::where('entity_id', $entity->id)->count());

        $listBefore = $this->getJson("/api/entities/{$entity->slug}/public/articles")->assertOk();
        $this->assertSame(10, $listBefore->json('meta.total') ?? count($listBefore->json('data')));

        // Downgrade: langganan kedaluwarsa jauh melewati grace -> jatuh ke paket default (limit 3).
        $subscription->update(['ends_at' => now()->subDays(30)]);

        $this->assertSame(10, EntityArticle::where('entity_id', $entity->id)->count(), 'Downgrade menghapus baris — ini bug.');

        $listAfter = $this->getJson("/api/entities/{$entity->slug}/public/articles")->assertOk();
        $afterCount = $listAfter->json('meta.total') ?? count($listAfter->json('data'));
        $this->assertSame(3, $afterCount, 'Tampilan publik tidak terpotong sesuai limit paket baru.');

        // Pembanding show-by-slug: artikel paling lama (di luar batas 3 terbaru) ikut tersembunyi lewat tautannya sendiri juga.
        $oldestSlug = $articles[0]->slug;
        $this->getJson("/api/entities/{$entity->slug}/public/articles/{$oldestSlug}")->assertStatus(404);

        $newestSlug = $articles[9]->slug;
        $this->getJson("/api/entities/{$entity->slug}/public/articles/{$newestSlug}")->assertOk();

        // Upgrade lagi -> artikel yang tersembunyi kembali muncul.
        $subscription->update(['plan_id' => $bigPlan->id, 'ends_at' => now()->addDays(20)]);

        $listRestored = $this->getJson("/api/entities/{$entity->slug}/public/articles")->assertOk();
        $restoredCount = $listRestored->json('meta.total') ?? count($listRestored->json('data'));
        $this->assertSame(10, $restoredCount, 'Artikel yang tersembunyi tidak kembali muncul sesudah upgrade.');

        $this->getJson("/api/entities/{$entity->slug}/public/articles/{$oldestSlug}")->assertOk();
    }

    // --- Nol kebocoran kolom internal di response publik ----------------------

    public function test_public_response_does_not_leak_internal_columns(): void
    {
        [, $entity] = $this->ownerWithEntity();
        $article = $this->createArticleDirect($entity, ['status' => 'published', 'published_at' => now()]);

        $show = $this->getJson("/api/entities/{$entity->slug}/public/articles/{$article->slug}")->assertOk();
        $list = $this->getJson("/api/entities/{$entity->slug}/public/articles")->assertOk();

        foreach (['entity_id', 'created_by', 'cover_media_id', 'deleted_at'] as $forbidden) {
            $this->assertArrayNotHasKey($forbidden, $show->json('data'));
        }

        foreach ($list->json('data') as $row) {
            foreach (['entity_id', 'created_by', 'cover_media_id', 'status', 'deleted_at'] as $forbidden) {
                $this->assertArrayNotHasKey($forbidden, $row);
            }
            $this->assertArrayNotHasKey('body', $row, 'Daftar artikel membawa body penuh — seharusnya excerpt saja.');
        }
    }

    // --- Nol endpoint pencarian kedua: artikel TIDAK masuk pencarian internal -

    public function test_article_title_is_not_found_via_directory_search_but_entity_name_is(): void
    {
        [, $entity] = $this->ownerWithEntity();
        $uniqueArticleTitle = 'Zonkeyplatypus Artikel '.Str::random(6);
        $this->createArticleDirect($entity, [
            'title' => $uniqueArticleTitle,
            'status' => 'published',
            'published_at' => now(),
        ]);

        $byArticleTitle = $this->getJson('/api/directory?q='.urlencode($uniqueArticleTitle))->assertOk();
        $this->assertCount(0, $byArticleTitle->json('data'), 'Judul artikel ikut muncul di pencarian direktori — ini melanggar §0.0e.');

        $byEntityName = $this->getJson('/api/directory?q='.urlencode($entity->name))->assertOk();
        $this->assertGreaterThan(0, count($byEntityName->json('data')), 'Pencarian nama entitas sendiri seharusnya tetap menemukan entitasnya.');
    }

    public function test_entity_articles_table_has_no_search_columns_or_indexes(): void
    {
        $columns = collect(DB::select(
            "SELECT column_name FROM information_schema.columns WHERE table_name = 'entity_articles'"
        ))->pluck('column_name');

        $this->assertFalse($columns->contains('search_vector'), 'entity_articles punya search_vector — melanggar §0.0e.');

        $indexes = collect(DB::select(
            "SELECT indexdef FROM pg_indexes WHERE tablename = 'entity_articles'"
        ))->pluck('indexdef');

        foreach ($indexes as $def) {
            $this->assertStringNotContainsStringIgnoringCase('gin', $def, 'Index GIN ditemukan di entity_articles.');
            $this->assertStringNotContainsStringIgnoringCase('gist_trgm', $def);
        }
    }

    // --- Sanitasi XSS pada body ------------------------------------------------

    public function test_body_is_sanitized_removing_script_iframe_and_javascript_links(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $dangerousBody = '<p>Halo</p><script>alert(1)</script>'
            .'<img src="x" onerror="alert(2)">'
            .'<iframe src="javascript:alert(3)"></iframe>'
            .'<a href="javascript:alert(4)">klik</a>';

        $store = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/articles", [
            'title' => 'Artikel Berbahaya', 'body' => $dangerousBody,
        ])->assertStatus(201);

        $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/articles/{$store->json('data.id')}/publish")->assertOk();

        $public = $this->getJson("/api/entities/{$entity->slug}/public/articles/{$store->json('data.slug')}")->assertOk();
        $body = (string) $public->json('data.body');

        $this->assertStringNotContainsString('<script', $body);
        $this->assertStringNotContainsString('onerror', $body);
        $this->assertStringNotContainsString('<iframe', $body);
        $this->assertStringNotContainsString('javascript:', $body);
    }

    public function test_title_and_excerpt_containing_script_tag_are_stored_as_plain_text(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $store = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/articles", [
            'title' => 'Judul </script><script>alert(1)</script> Aneh',
            'body' => '<p>isi</p>',
        ])->assertStatus(201);

        // title/excerpt disimpan APA ADANYA (bukan HTML yang dirender
        // mentah oleh klien) — tanggung jawab escaping di sisi
        // tampilan (web), bukan di sini; yang dipastikan di sini
        // hanyalah tidak ada 500 dan nilainya tersimpan utuh sebagai
        // teks, tidak dieksekusi sebagai markup oleh server.
        $this->assertSame('Judul </script><script>alert(1)</script> Aneh', $store->json('data.title'));
    }

    // --- Validasi bentuk ---------------------------------------------------

    public function test_title_as_array_is_rejected_422_not_500(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $response = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/articles", [
            'title' => ['bukan', 'string'], 'body' => '<p>a</p>',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('title');
    }

    public function test_body_as_array_is_rejected_422_not_500(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $response = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/articles", [
            'title' => 'Judul', 'body' => ['bukan', 'string'],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('body');
    }

    public function test_a_body_without_text_is_rejected_on_create_and_update(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $article = $this->createArticleDirect($entity, ['body' => '<p>Asli</p>']);
        $base = "/api/entities/{$entity->ulid}/articles";

        foreach (['', '<p></p>', '<p>&nbsp;</p>', '<script>alert(1)</script>'] as $body) {
            $this->actingAs($owner, 'api')->postJson($base, ['title' => 'Judul', 'body' => $body])->assertJsonValidationErrors('body');
            $this->actingAs($owner, 'api')->putJson("{$base}/{$article->ulid}", ['body' => $body])->assertJsonValidationErrors('body');
        }
        $this->assertSame('<p>Asli</p>', $article->fresh()->body);

        // Tanpa `body` sama sekali tetap boleh; dengan `body` dibersihkan.
        $this->actingAs($owner, 'api')->putJson("{$base}/{$article->ulid}", ['title' => 'Baru'])->assertOk()->assertJsonPath('data.body', '<p>Asli</p>');
        $this->actingAs($owner, 'api')->putJson("{$base}/{$article->ulid}", ['body' => '<blockquote><p>Kutipan</p></blockquote><script>1</script>'])
            ->assertOk()->assertJsonPath('data.body', '<blockquote><p>Kutipan</p></blockquote>');
    }

    public function test_old_articles_without_paragraphs_are_wrapped_once_and_html_ones_are_untouched(): void
    {
        [, $entity] = $this->ownerWithEntity();
        $plain = $this->createArticleDirect($entity, ['title' => 'Polos', 'body' => "Kopi &amp; <strong>teh</strong>\n\nSenin\nSelasa"]);
        $html = $this->createArticleDirect($entity, ['title' => 'Html', 'body' => "<h2>Judul</h2>\n\n<p>Isi</p>"]);
        $migration = require database_path('migrations/2025_01_01_000290_wrap_plain_article_bodies_in_paragraphs.php');

        $migration->up();
        $migration->up();

        $this->assertSame('<p>Kopi &amp; <strong>teh</strong></p><p>Senin<br />Selasa</p>', $plain->fresh()->body);
        $this->assertSame("<h2>Judul</h2>\n\n<p>Isi</p>", $html->fresh()->body);
    }

    // --- Gate wewenang langsung di update/destroy -----------------------------

    public function test_owner_vs_member_without_manage_permission_on_update_and_destroy(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $articleForMember = $this->createArticleDirect($entity, ['title' => 'Dicoba Operator']);
        $articleForOwner = $this->createArticleDirect($entity, ['title' => 'Milik Owner']);

        $plainOperator = $this->addOperator($entity, []); // nol izin artikel

        $memberUpdate = $this->actingAs($plainOperator, 'api')->putJson("/api/entities/{$entity->ulid}/articles/{$articleForMember->ulid}", ['title' => 'Paksa']);
        $memberDestroy = $this->actingAs($plainOperator, 'api')->deleteJson("/api/entities/{$entity->ulid}/articles/{$articleForMember->ulid}");
        $ownerUpdate = $this->actingAs($owner, 'api')->putJson("/api/entities/{$entity->ulid}/articles/{$articleForOwner->ulid}", ['title' => 'Diubah Owner']);

        $memberUpdate->assertStatus(403);
        $this->assertArrayNotHasKey('feature', $memberUpdate->json(), '403 izin polos tidak boleh menyebut feature.');
        $memberDestroy->assertStatus(403);
        $this->assertNotNull(EntityArticle::find($articleForMember->id), 'Operator tanpa izin berhasil menghapus — seharusnya ditolak.');

        $ownerUpdate->assertOk();
        $this->assertSame('Diubah Owner', $articleForOwner->fresh()->title);
    }

    // --- Cover image --------------------------------------------------------

    public function test_cover_image_upload_converts_to_webp(): void
    {
        Storage::fake('r2');
        config(['media.max_edge.article' => 300]);
        [$owner, $entity] = $this->ownerWithEntity();
        $article = $this->createArticleDirect($entity);

        $response = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/articles/{$article->ulid}/image", [
                'file' => UploadedFile::fake()->image('cover.png', 600, 400),
            ]);

        $this->assertContains($response->status(), [200, 201], $response->getContent());

        $stored = Storage::disk('r2')->allFiles();
        $this->assertCount(1, $stored);
        $this->assertStringEndsWith('.webp', $stored[0]);
        $this->assertSame(300, getimagesizefromstring(Storage::disk('r2')->get($stored[0]))[0]);
        $this->assertNotNull($article->fresh()->cover_media_id);
    }

    public function test_cover_image_upload_too_large_is_rejected_422(): void
    {
        Storage::fake('r2');
        [$owner, $entity] = $this->ownerWithEntity();
        $article = $this->createArticleDirect($entity);

        $response = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/articles/{$article->ulid}/image", [
                'file' => UploadedFile::fake()->create('besar.png', 11 * 1024, 'image/png'),
            ]);

        $response->assertStatus(422);
        $this->assertEmpty(Storage::disk('r2')->allFiles());
        $this->assertNull($article->fresh()->cover_media_id);
    }

    // --- Entitas draft: artikelnya tidak punya jalur lain ke publik ----------

    public function test_articles_of_draft_entity_are_not_visible_to_anonymous(): void
    {
        [, $entity] = $this->ownerWithEntity(status: 'draft');
        $this->createArticleDirect($entity, ['status' => 'published', 'published_at' => now()]);

        $this->getJson("/api/entities/{$entity->slug}/public/articles")->assertStatus(404);
    }

    // --- Bentuk daftar artikel di profil publik ------------------------------

    public function test_layout_changes_articles_of_that_entity_only_and_not_its_catalog(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        [, $other] = $this->ownerWithEntity();
        $url = "/api/entities/{$entity->ulid}/articles/layout";

        $this->getJson("/api/entities/{$entity->slug}/public")->assertOk()->assertJsonPath('data.article_layout', 'list');

        $this->actingAs($owner, 'api')->putJson($url, ['layout' => 'grid'])
            ->assertOk()
            ->assertJsonPath('data.article_layout', 'grid');

        $this->getJson("/api/entities/{$entity->slug}/public")
            ->assertJsonPath('data.article_layout', 'grid')
            ->assertJsonPath('data.catalog_layout', 'list');
        $this->getJson("/api/entities/{$other->slug}/public")->assertJsonPath('data.article_layout', 'list');

        $this->actingAs($owner, 'api')->putJson($url, ['layout' => 'carousel'])->assertStatus(422)->assertJsonValidationErrors('layout');
        $this->assertSame('grid', $entity->fresh()->article_layout);
    }

    /** Izin menerbitkan saja tidak cukup; pemilik entitas lain ditolak. */
    public function test_layout_requires_manage_permission_on_that_entity(): void
    {
        [, $entity] = $this->ownerWithEntity();
        [$otherOwner] = $this->ownerWithEntity();
        $publisher = $this->addOperator($entity, ['entity.articles.publish']);
        $writer = $this->addOperator($entity, ['entity.articles.manage']);

        $put = fn (User $user) => $this->actingAs($user, 'api')
            ->putJson("/api/entities/{$entity->ulid}/articles/layout", ['layout' => 'grid']);

        $put($publisher)->assertStatus(403);
        $put($otherOwner)->assertStatus(403);
        $this->assertSame('list', $entity->fresh()->article_layout);

        $put($writer)->assertOk();
        $this->assertSame('grid', $entity->fresh()->article_layout);
    }
}
