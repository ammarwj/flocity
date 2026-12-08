<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Permission;
use App\Models\User;
use App\Services\EntitySlugService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Probe independen atas kebocoran di permukaan PUBLIK.
 *
 * Ditulis terpisah dari agent pembangun fiturnya dan menguji dari sudut
 * orang luar yang tidak login sama sekali. Yang dicari bukan "apakah
 * direktori bekerja", tapi tiga hal yang baru terlihat kalau dicari:
 *
 *   1. Draft orang lain bocor lewat SEARCH. Query search yang lupa
 *      `published()` tidak akan terlihat di test yang hanya mencari
 *      entitas milik sendiri.
 *   2. Draft membalas 403 alih-alih 404 di konteks publik — 403
 *      memberi tahu orang luar bahwa slug itu terpakai.
 *   3. Kolom internal ikut di response publik (`created_by`,
 *      `deleted_at`, id numerik). Serializer yang mengembalikan
 *      seluruh model adalah kebocoran yang menunggu (CLAUDE.md).
 */
class PublicLeakProbeTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::create([
            'slug' => 'kat-'.Str::random(8),
            'name' => 'Kategori Probe',
            'sort_order' => 0,
            'is_active' => true,
        ]);
    }

    private function entity(string $name, string $status): Entity
    {
        $entity = Entity::create([
            'ulid' => (string) Str::ulid(),
            'slug' => Str::slug($name).'-'.Str::random(6),
            'name' => $name,
            'primary_category_id' => $this->category->id,
            'status' => $status,
            'published_at' => $status === 'published' ? now() : null,
            'created_by' => User::factory()->create()->id,
        ]);

        return $entity->fresh();
    }

    /**
     * Dua entitas bernama SAMA PERSIS, satu published satu draft.
     * Pencarian oleh anonim hanya boleh mengembalikan yang published.
     *
     * Nama yang sama persis itu inti pembandingnya: kalau search lupa
     * menyaring status, keduanya muncul dan selisihnya tidak bisa
     * dijelaskan sebagai relevansi.
     */
    public function test_search_never_returns_someone_elses_draft(): void
    {
        $nama = 'Warung Probe Sangat Unik '.Str::random(5);

        $published = $this->entity($nama, 'published');
        $draft = $this->entity($nama, 'draft');

        $response = $this->getJson('/api/directory?q='.urlencode($nama));
        $response->assertOk();

        $body = $response->getContent();

        $this->assertStringContainsString(
            $published->slug,
            $body,
            'Entitas published tidak muncul di pencarian — probe tidak menguji apa pun.'
        );

        $this->assertStringNotContainsString(
            $draft->slug,
            $body,
            'DRAFT bocor lewat pencarian publik.'
        );
    }

    /**
     * Draft juga tidak boleh muncul di daftar direktori tanpa query.
     */
    public function test_directory_listing_excludes_drafts_for_anonymous(): void
    {
        $published = $this->entity('Terbit Probe '.Str::random(5), 'published');
        $draft = $this->entity('Draf Probe '.Str::random(5), 'draft');

        $body = $this->getJson('/api/directory')->assertOk()->getContent();

        $this->assertStringContainsString($published->slug, $body);
        $this->assertStringNotContainsString($draft->slug, $body, 'Draft muncul di direktori publik.');
    }

    /**
     * Konteks publik: draft wajib **404**, bukan 403.
     *
     * Pembandingnya entitas published pada endpoint yang sama — kalau
     * keduanya 404, yang terjadi adalah route-nya salah, bukan gate-nya
     * bekerja.
     */
    public function test_unpublished_profile_is_404_not_403_for_anonymous(): void
    {
        $published = $this->entity('Publik Probe '.Str::random(5), 'published');
        $draft = $this->entity('Rahasia Probe '.Str::random(5), 'draft');

        $this->getJson("/api/entities/{$published->slug}/public")->assertOk();

        $this->getJson("/api/entities/{$draft->slug}/public")
            ->assertStatus(404);
    }

    /**
     * Kolom internal tidak pernah ikut di response publik.
     */
    public function test_public_profile_hides_internal_columns(): void
    {
        $entity = $this->entity('Bersih Probe '.Str::random(5), 'published');

        $json = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk()->json();
        $data = $json['data'] ?? $json;

        foreach (['created_by', 'deleted_at', 'primary_category_id', 'search_vector'] as $bocor) {
            $this->assertArrayNotHasKey(
                $bocor,
                $data,
                "Kolom internal `{$bocor}` ikut di response publik."
            );
        }

        // Primary key auto-increment tidak pernah keluar (PRD §9.2 aturan 3).
        if (array_key_exists('id', $data)) {
            $this->assertFalse(
                is_int($data['id']),
                'Field `id` berisi integer — itu primary key auto-increment, bukan ULID.'
            );
        }
    }

    /**
     * Slug lama tetap hidup sesudah nama berubah. QR Code yang sudah
     * dicetak tidak bisa dicetak ulang (CLAUDE.md, PRD §6.9).
     *
     * Diuji dari sisi ANONIM, lewat HTTP, bukan lewat service — yang
     * memindai QR adalah orang lewat, bukan pemilik yang sudah login.
     */
    public function test_old_slug_still_resolves_for_anonymous_after_rename(): void
    {
        $role = EntityRole::factory()->create(['slug' => 'owner']);
        $owner = User::factory()->create();

        /*
         * DB test tidak ter-seed, jadi role `owner` buatan factory belum
         * punya permission apa pun. Wewenang di sini datang dari izin,
         * bukan dari nama role — jadi ia harus diberikan eksplisit,
         * persis seperti di produksi.
         */
        $permission = Permission::firstOrCreate(
            ['slug' => 'entity.profile.manage'],
            ['scope' => 'entity', 'description' => 'entity.profile.manage']
        );

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);

        /*
         * Entitas dibuat lewat EntitySlugService, bukan `Entity::create`
         * dengan slug karangan. Kalau slug awalnya sudah berakhiran acak,
         * `unique()` hanya menambah akhiran dan slug-nya tidak pernah
         * benar-benar berganti — probe-nya yang tidak menguji apa pun,
         * bukan kodenya yang salah.
         */
        $entity = Entity::create([
            'ulid' => (string) Str::ulid(),
            'slug' => app(EntitySlugService::class)->unique('Nama Lama Probe'),
            'name' => 'Nama Lama Probe',
            'primary_category_id' => $this->category->id,
            'status' => 'published',
            'published_at' => now(),
            'created_by' => User::factory()->create()->id,
        ])->fresh();

        $slugLama = $entity->slug;

        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $owner->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        // Ubah nama lewat jalur aplikasi, bukan update kolom langsung.
        $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$entity->ulid}", ['name' => 'Nama Baru Probe'])
            ->assertOk();

        $slugBaru = $entity->fresh()->slug;

        $this->assertNotSame(
            $slugLama,
            $slugBaru,
            'Slug tidak berganti saat nama berganti — arsip slug tidak teruji.'
        );

        // Slug BARU membuka profil.
        $this->getJson("/api/entities/{$slugBaru}/public")->assertOk();

        // Slug LAMA tetap mengarah ke profil yang benar (200 atau 301/302).
        $lama = $this->getJson("/api/entities/{$slugLama}/public");

        $this->assertContains(
            $lama->status(),
            [200, 301, 302, 308],
            "Slug lama `{$slugLama}` mati sesudah ganti nama — QR Code yang sudah dicetak jadi tidak berguna."
        );
    }
}
