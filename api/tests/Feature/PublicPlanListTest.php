<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\Plan;
use App\Models\PlatformRole;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `GET /api/plans` — halaman harga publik (Phase 2 Tahap 8 prasyarat,
 * docs/api-contract.md §6 "Publik"). Pembanding wajib ada di tiap test
 * di sini: paket aktif vs nonaktif, dua paket dengan feature key sama
 * tapi value berbeda, dan admin mengubah value lalu GET berikutnya
 * sudah membacanya tanpa restart apa pun — acceptance "tanpa deploy"
 * yang sama (CLAUDE.md "Paket & batas fitur") diterapkan ke jalur
 * publik.
 */
class PublicPlanListTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_active_plans_appear_while_inactive_plan_still_exists_in_db(): void
    {
        $active = Plan::factory()->create(['is_active' => true, 'sort_order' => 1]);
        $inactive = Plan::factory()->create(['is_active' => false, 'sort_order' => 2]);

        $response = $this->getJson('/api/plans')->assertOk();

        $ids = collect($response->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($active->ulid));
        $this->assertFalse($ids->contains($inactive->ulid));

        // Pembanding: baris nonaktif masih ada di DB, bukan terhapus —
        // ia hanya tidak muncul di daftar publik.
        $this->assertSame(2, Plan::count());
        $this->assertSame(1, Plan::active()->count());
    }

    public function test_two_plans_with_same_feature_key_show_different_values(): void
    {
        $feature = Feature::factory()->limit()->create(['key' => 'gallery_limit']);

        $basic = Plan::factory()->create(['is_active' => true, 'sort_order' => 1]);
        $basic->features()->attach($feature->id, ['value' => 10, 'enabled' => true]);

        $advance = Plan::factory()->create(['is_active' => true, 'sort_order' => 2]);
        $advance->features()->attach($feature->id, ['value' => 30, 'enabled' => true]);

        $response = $this->getJson('/api/plans')->assertOk();

        $data = collect($response->json('data'))->keyBy('id');

        $basicFeature = collect($data[$basic->ulid]['features'])->firstWhere('key', 'gallery_limit');
        $advanceFeature = collect($data[$advance->ulid]['features'])->firstWhere('key', 'gallery_limit');

        $this->assertSame(10, $basicFeature['value']);
        $this->assertSame(30, $advanceFeature['value']);
        $this->assertNotSame($basicFeature['value'], $advanceFeature['value']);
    }

    public function test_feature_value_changed_via_admin_endpoint_reflects_on_next_public_request(): void
    {
        (new RoleSeeder)->run();
        (new PermissionSeeder)->run();
        $superAdminRole = PlatformRole::where('slug', 'super_admin')->firstOrFail();
        $admin = User::factory()->create(['platform_role_id' => $superAdminRole->id]);

        $feature = Feature::factory()->limit()->create(['key' => 'gallery_limit']);
        $plan = Plan::factory()->create(['is_active' => true]);
        $plan->features()->attach($feature->id, ['value' => 5, 'enabled' => true]);

        $before = $this->getJson('/api/plans')->assertOk();
        $beforeValue = collect($before->json('data'))->firstWhere('id', $plan->ulid)['features'][0]['value'];
        $this->assertSame(5, $beforeValue);

        $this->actingAs($admin)
            ->putJson("/api/admin/plans/{$plan->ulid}/features", [
                'features' => [['key' => 'gallery_limit', 'value' => 50]],
            ])->assertOk();

        $after = $this->getJson('/api/plans')->assertOk();
        $afterValue = collect($after->json('data'))->firstWhere('id', $plan->ulid)['features'][0]['value'];
        $this->assertSame(50, $afterValue);
        $this->assertNotSame($beforeValue, $afterValue);
    }

    public function test_response_does_not_leak_internal_columns(): void
    {
        $plan = Plan::factory()->create(['is_active' => true]);

        $response = $this->getJson('/api/plans')->assertOk();

        $row = collect($response->json('data'))->firstWhere('id', $plan->ulid);

        $this->assertArrayHasKey('id', $row);
        $this->assertSame($plan->ulid, $row['id']);
        $this->assertArrayNotHasKey('plan_id', $row);
        $this->assertArrayNotHasKey('created_at', $row);
        $this->assertArrayNotHasKey('updated_at', $row);
        $this->assertArrayNotHasKey('is_active', $row);
    }

    public function test_plans_are_ordered_by_sort_order(): void
    {
        $third = Plan::factory()->create(['is_active' => true, 'sort_order' => 3]);
        $first = Plan::factory()->create(['is_active' => true, 'sort_order' => 1]);
        $second = Plan::factory()->create(['is_active' => true, 'sort_order' => 2]);

        $response = $this->getJson('/api/plans')->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->values()->all();

        $this->assertSame([$first->ulid, $second->ulid, $third->ulid], $ids);
    }
}
