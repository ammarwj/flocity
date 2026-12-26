<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityLocation;
use App\Models\Feature;
use App\Models\Plan;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Halaman per kota dan kategori: angkanya harus sama dengan isi direktorinya. */
class DirectoryAreasTest extends TestCase
{
    use RefreshDatabase;

    private Category $food;

    private Category $school;

    private Regency $kupang;

    private Regency $ende;

    protected function setUp(): void
    {
        parent::setUp();
        $this->food = Category::factory()->create(['slug' => 'kuliner', 'sort_order' => 1]);
        $this->school = Category::factory()->create(['slug' => 'pendidikan', 'sort_order' => 2]);
        $province = Province::create(['code' => '53', 'name' => 'Nusa Tenggara Timur']);
        $this->kupang = Regency::create(['code' => '53.71', 'name' => 'Kota Kupang', 'province_id' => $province->id]);
        $this->ende = Regency::create(['code' => '53.08', 'name' => 'Kabupaten Ende', 'province_id' => $province->id]);
    }

    private function entity(Category $category, ?Regency $regency, array $attributes = []): Entity
    {
        $entity = Entity::factory()->published()->create($attributes + ['primary_category_id' => $category->id]);
        if ($regency) {
            EntityLocation::updateOrCreate(['entity_id' => $entity->id], ['province_id' => $regency->province_id, 'regency_id' => $regency->id]);
        }

        return $entity;
    }

    /** @return array<string, int> "kategori|kota" => jumlah */
    private function totals(): array
    {
        return collect($this->getJson('/api/directory/areas')->assertOk()->json('data'))
            ->mapWithKeys(fn ($row) => [($row['category'] ?? '*').'|'.($row['regency']['slug'] ?? '*') => $row['total']])
            ->all();
    }

    public function test_counts_only_published_entities_and_lists_only_filled_areas(): void
    {
        $this->entity($this->food, $this->kupang);
        $this->entity($this->food, $this->kupang);
        $this->entity($this->school, $this->ende);
        $this->entity($this->food, null);
        $this->entity($this->food, $this->ende, ['status' => 'draft']);
        $this->entity($this->school, $this->kupang, ['status' => 'suspended']);

        $this->assertEquals([
            '*|*' => 4, '*|kota-kupang' => 2, '*|kabupaten-ende' => 1,
            'kuliner|*' => 3, 'kuliner|kota-kupang' => 2,
            'pendidikan|*' => 1, 'pendidikan|kabupaten-ende' => 1,
        ], $this->totals());

        $this->getJson('/api/directory/areas')->assertJsonFragment(['regency' => [
            'code' => '53.71', 'slug' => 'kota-kupang', 'name' => 'Kota Kupang',
            'province' => ['code' => '53', 'name' => 'Nusa Tenggara Timur'],
        ]]);
    }

    public function test_an_inactive_category_has_no_area_but_its_entities_still_count_in_the_total(): void
    {
        $this->entity($this->food, $this->kupang);
        $this->entity($this->school, $this->kupang);
        $this->school->update(['is_active' => false]);

        $this->assertEquals(
            ['*|*' => 2, '*|kota-kupang' => 2, 'kuliner|*' => 1, 'kuliner|kota-kupang' => 1],
            $this->totals()
        );
    }

    public function test_every_total_equals_the_directory_total_including_extra_categories(): void
    {
        $feature = Feature::firstOrCreate(['key' => 'multi_category'], ['name' => 'Kategori', 'type' => 'limit', 'unit' => 'kategori']);
        foreach ([2 => $this->kupang, 1 => $this->ende] as $limit => $regency) {
            $plan = Plan::factory()->create(['slug' => "uji-{$limit}", 'is_default' => false]);
            $plan->features()->attach($feature->id, ['value' => $limit, 'enabled' => true]);
            $entity = $this->entity($this->food, $regency);
            $entity->categories()->attach($this->school->id);
            Subscription::factory()->active()->create(['entity_id' => $entity->id, 'plan_id' => $plan->id]);
        }

        // Paket berbatas 2 menampilkan kategori tambahannya, paket berbatas 1 tidak.
        $totals = $this->totals();
        $this->assertSame(1, $totals['pendidikan|kota-kupang'] ?? null);
        $this->assertArrayNotHasKey('pendidikan|kabupaten-ende', $totals);

        foreach ($this->getJson('/api/directory/areas')->json('data') as $row) {
            $query = http_build_query(array_filter(['category' => $row['category'], 'regency' => $row['regency']['code'] ?? null]));
            $this->assertSame($row['total'], $this->getJson("/api/directory?{$query}")->json('meta.total'), $query);
        }
    }

    public function test_empty_directory_is_an_empty_list(): void
    {
        $this->getJson('/api/directory/areas')->assertOk()->assertExactJson(['data' => []]);
    }
}
