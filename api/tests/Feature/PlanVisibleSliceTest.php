<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Feature;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\FeatureResolver;
use App\Support\PlanVisibleSlice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Phase 4 Tahap 1 (docs/phase4-progress.md §0.2, §"Tahap 1"). Belum ada
 * tabel katalog/artikel/formulir sungguhan (Tahap 2+), jadi test di sini
 * memakai koleksi generik (`stdClass` dengan `sort_order`+`id`) untuk
 * membuktikan kontrak `PlanVisibleSlice` sendiri, lepas dari modul mana
 * pun yang nanti memanggilnya — persis seperti `EntityPublicResource`
 * memanggilnya untuk galeri.
 */
class PlanVisibleSliceTest extends TestCase
{
    use RefreshDatabase;

    private function feature(string $key): Feature
    {
        return Feature::firstOrCreate(
            ['key' => $key],
            ['name' => $key, 'type' => 'limit', 'unit' => null]
        );
    }

    private function entityWithLimit(string $key, int $limit): Entity
    {
        $plan = Plan::factory()->create();
        $plan->features()->attach($this->feature($key)->id, ['value' => $limit, 'enabled' => true]);

        $entity = Entity::factory()->create();

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);

        return $entity;
    }

    /**
     * @param  array<int, int>|null  $sortOrders
     */
    private function rows(int $count, ?array $sortOrders = null): Collection
    {
        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $items[] = (object) [
                'id' => $i + 1,
                'sort_order' => $sortOrders[$i] ?? $i,
            ];
        }

        return collect($items);
    }

    public function test_limit_zero_hides_all_rows(): void
    {
        $entity = $this->entityWithLimit('catalog_max_items', 0);

        $result = PlanVisibleSlice::take($this->rows(5), $entity, 'catalog_max_items');

        $this->assertCount(0, $result);
    }

    public function test_limit_less_than_row_count_cuts_the_tail(): void
    {
        $entity = $this->entityWithLimit('catalog_max_items', 3);

        $result = PlanVisibleSlice::take($this->rows(5), $entity, 'catalog_max_items');

        $this->assertCount(3, $result);
        $this->assertSame([1, 2, 3], $result->pluck('id')->all());
    }

    public function test_limit_equal_to_row_count_shows_all_rows(): void
    {
        $entity = $this->entityWithLimit('catalog_max_items', 5);

        $result = PlanVisibleSlice::take($this->rows(5), $entity, 'catalog_max_items');

        $this->assertCount(5, $result);
    }

    public function test_limit_greater_than_row_count_shows_all_rows_without_error(): void
    {
        $entity = $this->entityWithLimit('catalog_max_items', 100);

        $result = PlanVisibleSlice::take($this->rows(5), $entity, 'catalog_max_items');

        $this->assertCount(5, $result);
    }

    /**
     * Urutan potong DETERMINISTIK: tiga baris `sort_order` SAMA,
     * dipanggil 20 kali, hasil harus sama 20 kali — tie-break `id`.
     * Tanpa tie-break kedua, urutan Collection::sortBy pada kunci yang
     * seluruhnya sama tidak dijamin stabil lintas pemanggilan.
     */
    public function test_cut_order_is_deterministic_across_twenty_calls_when_sort_order_ties(): void
    {
        $entity = $this->entityWithLimit('catalog_max_items', 2);

        $items = collect([
            (object) ['id' => 3, 'sort_order' => 0],
            (object) ['id' => 1, 'sort_order' => 0],
            (object) ['id' => 2, 'sort_order' => 0],
        ]);

        $first = null;

        for ($i = 0; $i < 20; $i++) {
            $result = PlanVisibleSlice::take($items, $entity, 'catalog_max_items')->pluck('id')->all();

            if ($first === null) {
                $first = $result;
            }

            $this->assertSame($first, $result, "Urutan potong berubah pada percobaan ke-{$i}.");
        }

        // Tie-break id: 1, 2 (bukan 3, yang ditulis duluan di koleksi).
        $this->assertSame([1, 2], $first);
    }

    /**
     * Kontraknya sendiri mencegah `DELETE`: `PlanVisibleSlice` menerima
     * koleksi IN-MEMORY di sini, bukan query builder, dan tidak pernah
     * memanggil method tulis apa pun. Dibuktikan negatif: panggil
     * `take()` berulang, koleksi sumber tetap utuh sesudahnya.
     */
    public function test_does_not_mutate_or_delete_the_underlying_rows(): void
    {
        $entity = $this->entityWithLimit('catalog_max_items', 1);
        $items = $this->rows(5);

        PlanVisibleSlice::take($items, $entity, 'catalog_max_items');
        PlanVisibleSlice::take($items, $entity, 'catalog_max_items');

        $this->assertCount(5, $items);
        $this->assertSame([1, 2, 3, 4, 5], $items->pluck('id')->all());
    }

    /**
     * Pasangan CLAUDE.md "langganan milik entitas, bukan akun": dua
     * entitas dalam SATU akun dengan paket berbeda, batas katalog dan
     * artikel masing-masing diambil dari entitasnya SENDIRI. Assert
     * satu entitas akan lolos walau batasnya diambil dari akun.
     */
    public function test_two_entities_under_one_account_different_plans_have_independent_catalog_and_article_limits(): void
    {
        $smallPlan = Plan::factory()->create();
        $smallPlan->features()->attach($this->feature('catalog_max_items')->id, ['value' => 2, 'enabled' => true]);
        $smallPlan->features()->attach($this->feature('articles_max')->id, ['value' => 1, 'enabled' => true]);

        $bigPlan = Plan::factory()->create();
        $bigPlan->features()->attach($this->feature('catalog_max_items')->id, ['value' => 20, 'enabled' => true]);
        $bigPlan->features()->attach($this->feature('articles_max')->id, ['value' => 10, 'enabled' => true]);

        // SATU akun, dua entitas — ownership sendiri tidak relevan untuk
        // resolvernya (ia menerima Entity, tidak pernah User), tapi
        // disiapkan di sini supaya skenarionya jujur: akun yang sama
        // benar-benar mengelola keduanya.
        $account = User::factory()->create();

        $smallEntity = Entity::factory()->create();
        $bigEntity = Entity::factory()->create();

        Subscription::factory()->active()->create(['entity_id' => $smallEntity->id, 'plan_id' => $smallPlan->id]);
        Subscription::factory()->active()->create(['entity_id' => $bigEntity->id, 'plan_id' => $bigPlan->id]);

        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
        foreach ([$smallEntity, $bigEntity] as $entity) {
            EntityMember::create([
                'entity_id' => $entity->id,
                'user_id' => $account->id,
                'entity_role_id' => $role->id,
                'accepted_at' => now(),
            ]);
        }

        $this->assertSame(2, FeatureResolver::limit($smallEntity, 'catalog_max_items'));
        $this->assertSame(20, FeatureResolver::limit($bigEntity, 'catalog_max_items'));
        $this->assertSame(1, FeatureResolver::limit($smallEntity, 'articles_max'));
        $this->assertSame(10, FeatureResolver::limit($bigEntity, 'articles_max'));

        $this->assertCount(2, PlanVisibleSlice::take($this->rows(5), $smallEntity, 'catalog_max_items'));
        $this->assertCount(5, PlanVisibleSlice::take($this->rows(5), $bigEntity, 'catalog_max_items'));
    }
}
