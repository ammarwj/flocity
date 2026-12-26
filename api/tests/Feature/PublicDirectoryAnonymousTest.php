<?php

namespace Tests\Feature;

use App\Models\Entity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pasangan (d) CLAUDE.md "setiap akses ke data entitas tersaring
 * keanggotaan, di satu tempat" — direktori publik TIDAK tersaring
 * keanggotaan sama sekali. Pengunjung anonim (tanpa login, tanpa
 * keanggotaan apa pun) tetap melihat entitas published milik orang
 * lain, dan entitas draft/unpublished tidak pernah muncul. Membuktikan
 * Entity::scopePublished() bukan Entity::scopeAccessibleBy().
 *
 * Diperbarui Phase 1: `/api/directory` sekarang dilayani
 * `DirectoryController` dan membungkus koleksi sebagai
 * `{data: [...], meta: {...}}` (docs/api-contract.md §2 "Sukses —
 * koleksi berhalaman") — sebelumnya array JSON mentah dari controller
 * minimal Phase 0. Assersi dipindah ke `response.json('data')`, bukan
 * `response.json()`; perilaku yang diuji (published vs draft) tidak
 * berubah.
 */
class PublicDirectoryAnonymousTest extends TestCase
{
    use RefreshDatabase;

    public function test_anonymous_visitor_sees_published_entities_but_not_draft_ones(): void
    {
        $published = Entity::factory()->published()->create(['name' => 'Toko Published']);
        $draft = Entity::factory()->create(['name' => 'Toko Draft', 'status' => 'draft']);
        $unpublished = Entity::factory()->create(['name' => 'Toko Unpublished', 'status' => 'unpublished']);

        // Tidak ada actingAs() -> sesi benar-benar anonim (PRD §14).
        $response = $this->getJson('/api/directory')->assertOk();

        $slugs = collect($response->json('data'))->pluck('slug')->all();

        $this->assertContains($published->slug, $slugs);
        $this->assertNotContains($draft->slug, $slugs);
        $this->assertNotContains($unpublished->slug, $slugs);
    }

    /** Batas atas berlaku, dan entitas berwaktu terbit sama tidak kembar atau terlewat antar halaman. */
    public function test_per_page_is_capped_and_pages_never_overlap(): void
    {
        Entity::factory()->published()->count(105)->create(['published_at' => now()->startOfDay()]);

        $slugs = fn (string $query) => collect($this->getJson("/api/directory{$query}")->assertOk()->json('data'))->pluck('slug');

        $this->assertCount(20, $slugs(''));
        $this->assertCount(60, $slugs('?per_page=60'));
        $this->assertCount(100, $slugs('?per_page=9999'));
        $this->assertCount(20, $slugs('?per_page[]=5'));
        $this->assertCount(20, $slugs('?per_page=-1'));

        $both = $slugs('?per_page=100')->merge($slugs('?per_page=100&page=2'));
        $this->assertCount(105, $both->unique());
    }
}
