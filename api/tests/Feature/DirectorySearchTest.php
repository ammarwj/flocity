<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityLocation;
use App\Models\Province;
use App\Models\Regency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/api-contract.md §7 Search — "Pencarian HANYA menjangkau entitas
 * terpublikasi... Uji dengan membandingkan: satu entitas published dan
 * satu draft dengan nama sama persis; cari namanya, assert hanya yang
 * published muncul."
 */
class DirectorySearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_searching_by_name_returns_only_the_published_entity_not_the_draft_with_same_name(): void
    {
        $published = Entity::factory()->published()->create(['name' => 'Kopi Nusantara Jaya']);
        $draft = Entity::factory()->create(['name' => 'Kopi Nusantara Jaya', 'status' => 'draft']);

        $response = $this->getJson('/api/directory?q=Kopi+Nusantara')->assertOk();
        $slugs = collect($response->json('data'))->pluck('slug')->all();

        $this->assertContains($published->slug, $slugs);
        $this->assertNotContains($draft->slug, $slugs);
    }

    /**
     * ILIKE/trigram — PRD kebiasaan MySQL "LIKE" peka huruf besar/kecil
     * tidak berlaku di sini; pencarian huruf kecil wajib menemukan nama
     * yang ditulis dengan huruf besar (CLAUDE.md "Data & migration —
     * PostgreSQL": "Pencarian nama entitas... akan gagal menemukan
     * 'Kopi Nusantara' saat user mengetik 'kopi'").
     */
    public function test_search_is_case_insensitive(): void
    {
        $entity = Entity::factory()->published()->create(['name' => 'Kopi Nusantara']);

        $response = $this->getJson('/api/directory?q=kopi')->assertOk();
        $slugs = collect($response->json('data'))->pluck('slug')->all();

        $this->assertContains($entity->slug, $slugs);
    }

    public function test_filtering_by_category_only_returns_entities_in_that_category(): void
    {
        $categoryA = Category::factory()->create(['is_active' => true]);
        $categoryB = Category::factory()->create(['is_active' => true]);

        $inA = Entity::factory()->published()->create(['primary_category_id' => $categoryA->id]);
        $inB = Entity::factory()->published()->create(['primary_category_id' => $categoryB->id]);

        $response = $this->getJson("/api/directory?category={$categoryA->slug}")->assertOk();
        $slugs = collect($response->json('data'))->pluck('slug')->all();

        $this->assertContains($inA->slug, $slugs);
        $this->assertNotContains($inB->slug, $slugs);
    }

    public function test_filtering_by_province_only_returns_entities_located_there(): void
    {
        $provinceA = Province::create(['code' => '99', 'name' => 'Provinsi A']);
        $provinceB = Province::create(['code' => '98', 'name' => 'Provinsi B']);
        $regencyA = Regency::create(['code' => '99.01', 'name' => 'Kabupaten A', 'province_id' => $provinceA->id]);
        $regencyB = Regency::create(['code' => '98.01', 'name' => 'Kabupaten B', 'province_id' => $provinceB->id]);

        $inA = Entity::factory()->published()->create();
        EntityLocation::create(['entity_id' => $inA->id, 'province_id' => $provinceA->id, 'regency_id' => $regencyA->id]);

        $inB = Entity::factory()->published()->create();
        EntityLocation::create(['entity_id' => $inB->id, 'province_id' => $provinceB->id, 'regency_id' => $regencyB->id]);

        $response = $this->getJson("/api/directory?province={$provinceA->code}")->assertOk();
        $slugs = collect($response->json('data'))->pluck('slug')->all();

        $this->assertContains($inA->slug, $slugs);
        $this->assertNotContains($inB->slug, $slugs);
    }
}
