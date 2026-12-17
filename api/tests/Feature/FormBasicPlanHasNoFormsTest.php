<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFormFixtures;
use Tests\TestCase;

/**
 * Keputusan user 2026-12-17: formulir kustom fitur berbayar yang
 * TIDAK ada di Basic. Test memakai `PlanSeeder` SUNGGUHAN — test yang
 * merakit paketnya sendiri akan hijau walau seeder-nya salah, dan
 * seeder itulah yang sampai ke production.
 */
class FormBasicPlanHasNoFormsTest extends TestCase
{
    use BuildsFormFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
        (new PlanSeeder)->run();
    }

    private function featureValue(string $plan, string $key): ?object
    {
        return DB::table('plan_features')
            ->join('plans', 'plans.id', '=', 'plan_features.plan_id')
            ->join('features', 'features.id', '=', 'plan_features.feature_id')
            ->where('plans.slug', $plan)->where('features.key', $key)
            ->select('plan_features.*')->first();
    }

    private function entityOn(string $planSlug): array
    {
        $entity = $this->makeEntity();
        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => Plan::where('slug', $planSlug)->firstOrFail()->id,
        ]);

        return [$entity, $this->memberOf($entity, 'owner')];
    }

    public function test_seeder_gives_basic_neither_forms_nor_field_limit_while_advance_has_both(): void
    {
        $this->assertNull($this->featureValue('basic', 'custom_forms'));
        $this->assertNull($this->featureValue('basic', 'form_fields_max'), 'Angka batas field tanpa formulir menyesatkan.');

        $this->assertNotNull($this->featureValue('advance', 'custom_forms'));
        $this->assertNotNull($this->featureValue('advance', 'form_fields_max'));
        $this->assertNotNull($this->featureValue('premium', 'custom_forms'));
    }

    public function test_basic_entity_cannot_create_a_form_with_a_feature_refusal_but_advance_can(): void
    {
        [$basicEntity, $basicOwner] = $this->entityOn('basic');
        [$advEntity, $advOwner] = $this->entityOn('advance');

        $refused = $this->actingAs($basicOwner, 'api')
            ->postJson("/api/entities/{$basicEntity->ulid}/forms", ['name' => 'Kontak'])
            ->assertForbidden();

        // 403 BER-feature (batas paket), bukan 403 izin polos dan bukan "belum diisi".
        $refused->assertJsonPath('feature', 'custom_forms')->assertJsonPath('limit', 0);
        $this->assertSame(0, DB::table('entity_forms')->where('entity_id', $basicEntity->id)->count());

        $this->actingAs($advOwner, 'api')
            ->postJson("/api/entities/{$advEntity->ulid}/forms", ['name' => 'Kontak'])
            ->assertCreated();
        $this->assertSame(1, DB::table('entity_forms')->where('entity_id', $advEntity->id)->count());
    }
}
