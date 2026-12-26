<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityLocation;
use App\Models\Feature;
use App\Models\Plan;
use App\Models\Province;
use App\Models\Subscription;
use App\Support\FeatureResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Pilihan di kategori ini" (`category_priority`): baris terpisah, urutan direktori tidak tersentuh. */
class DirectoryFeaturedTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::factory()->create(['slug' => 'kesehatan']);
    }

    private function plan(?bool $enabled, bool $default = false): Plan
    {
        $row = Feature::firstOrCreate(['key' => 'category_priority'], ['name' => 'Prioritas', 'type' => 'boolean', 'unit' => null]);
        $plan = Plan::factory()->create(['slug' => 'uji-'.uniqid(), 'is_default' => $default]);
        if ($enabled !== null) {
            $plan->features()->attach($row->id, ['value' => 0, 'enabled' => $enabled]);
        }

        return $plan;
    }

    private function entity(?bool $enabled = true, array $attributes = [], array $subscription = []): Entity
    {
        $entity = Entity::factory()->published()->create($attributes + ['primary_category_id' => $this->category->id]);
        Subscription::factory()->active()->create(['entity_id' => $entity->id, 'plan_id' => $this->plan($enabled)->id] + $subscription);

        return $entity;
    }

    /** @return list<string> */
    private function slugs(string $query = 'category=kesehatan', string $path = 'directory/featured'): array
    {
        return array_column($this->getJson("/api/{$path}?{$query}")->assertOk()->json('data'), 'slug');
    }

    public function test_only_published_entities_of_that_category_whose_plan_includes_it_are_listed_with_a_label(): void
    {
        $first = $this->entity();
        $second = $this->entity();
        $this->entity(false);
        $this->entity(null);
        $this->entity(true, ['status' => 'draft']);
        $elsewhere = $this->entity(true, ['primary_category_id' => Category::factory()->create(['slug' => 'wisata'])->id]);

        $this->assertEqualsCanonicalizing([$first->slug, $second->slug], $this->slugs());
        $this->assertSame([$elsewhere->slug], $this->slugs('category=wisata'));
        $this->assertSame([], $this->slugs(''));

        $labels = array_column($this->getJson('/api/directory/featured?category=kesehatan')->json('data'), 'sponsor_label');
        $this->assertSame(['Sponsor', 'Sponsor'], $labels);
    }

    public function test_the_directory_order_does_not_depend_on_the_plan(): void
    {
        $older = $this->entity(true, ['published_at' => now()->subDays(2)]);
        $newer = $this->entity(false, ['published_at' => now()->subDay()]);

        $this->assertSame([$older->slug], $this->slugs());
        $this->assertSame([$newer->slug, $older->slug], $this->slugs(path: 'directory'));
        $this->getJson('/api/directory?category=kesehatan')->assertJsonMissingPath('data.1.sponsor_label');
    }

    public function test_the_query_agrees_with_the_feature_resolver_through_expiry_and_the_default_plan(): void
    {
        $this->plan(false, default: true);
        $grace = (int) config('subscription.grace_days');
        $entities = [
            $this->entity(true, subscription: ['ends_at' => now()->subDays($grace)->addHour()]),
            $this->entity(true, subscription: ['ends_at' => now()->subDays($grace)->subHour()]),
            Entity::factory()->published()->create(['primary_category_id' => $this->category->id]),
        ];

        $expected = collect($entities)
            ->filter(fn (Entity $entity) => FeatureResolver::enabled($entity->fresh(), 'category_priority'))
            ->pluck('slug')->all();

        $this->assertSame([$entities[0]->slug], $expected);
        $this->assertSame($expected, $this->slugs());
    }

    public function test_places_are_limited_and_everyone_gets_a_turn(): void
    {
        config(['directory.featured_per_category' => 2]);
        $this->freezeTime();
        $all = collect(range(1, 4))->map(fn () => $this->entity()->slug)->all();

        $first = $this->slugs();
        $this->assertCount(2, $first);
        // Tetap sama di jam yang sama.
        $this->assertSame($first, $this->slugs());

        $seen = [];
        for ($hour = 0; $hour < 48; $hour++) {
            array_push($seen, ...$this->slugs());
            $this->travel(1)->hours();
        }
        $this->assertEqualsCanonicalizing($all, array_values(array_unique($seen)));
    }

    public function test_the_region_filter_applies(): void
    {
        $here = Province::create(['code' => '53', 'name' => 'NTT']);
        $there = Province::create(['code' => '31', 'name' => 'DKI']);
        $local = $this->entity();
        $remote = $this->entity();
        EntityLocation::create(['entity_id' => $local->id, 'province_id' => $here->id]);
        EntityLocation::create(['entity_id' => $remote->id, 'province_id' => $there->id]);

        $this->assertSame([$local->slug], $this->slugs('category=kesehatan&province=53'));
        $this->assertSame([$remote->slug], $this->slugs('category=kesehatan&province=31'));
    }
}
