<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\Plan;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 2 Tahap 1 — docs/phase2-progress.md §0.3 + CLAUDE.md invarian
 * "tidak ada nama paket di dalam kode". Pasangan pembanding wajib
 * .claude/agents/qa.md:
 *
 *  - partial unique index `plans.is_default`: INSERT kedua `true` GAGAL
 *    vs INSERT kedua `false` LOLOS.
 *  - dua paket, feature key SAMA, `value` BEDA → dua angka berbeda
 *    terbaca dari `plan_features`, bukan baris pertama berulang.
 *  - seeder dijalankan dua kali: jumlah baris sama, dan baris yang
 *    admin ubah manual tidak ditimpa balik oleh run kedua.
 *  - tepat satu `is_default` sesudah seed, dan itu paket berharga 0.
 *  - FK `plan_features.plan_id` sungguhan: hapus plan, baris pivotnya
 *    ikut terhapus (cascade), bukan tertinggal yatim.
 */
class PlanFeatureSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_second_default_plan_insert_is_rejected_by_partial_unique_index(): void
    {
        Plan::factory()->create(['is_default' => true, 'slug' => 'first-default']);

        $this->expectException(QueryException::class);

        Plan::factory()->create(['is_default' => true, 'slug' => 'second-default']);
    }

    public function test_second_non_default_plan_insert_is_allowed(): void
    {
        Plan::factory()->create(['is_default' => false, 'slug' => 'a']);
        Plan::factory()->create(['is_default' => false, 'slug' => 'b']);

        $this->assertSame(2, Plan::query()->count());
    }

    public function test_two_plans_read_different_numeric_limits_for_same_feature_key(): void
    {
        $feature = Feature::factory()->limit()->create(['key' => 'gallery_max_photos']);

        $basic = Plan::factory()->create(['slug' => 'basic-test']);
        $advance = Plan::factory()->create(['slug' => 'advance-test']);

        $basic->features()->attach($feature->id, ['value' => 10, 'enabled' => true]);
        $advance->features()->attach($feature->id, ['value' => 30, 'enabled' => true]);

        $basicValue = DB::table('plan_features')
            ->where('plan_id', $basic->id)
            ->where('feature_id', $feature->id)
            ->value('value');

        $advanceValue = DB::table('plan_features')
            ->where('plan_id', $advance->id)
            ->where('feature_id', $feature->id)
            ->value('value');

        $this->assertSame(10, $basicValue);
        $this->assertSame(30, $advanceValue);
        $this->assertNotSame($basicValue, $advanceValue);
    }

    public function test_seeder_run_twice_keeps_same_row_counts(): void
    {
        (new FeatureSeeder)->run();
        (new PlanSeeder)->run();

        $featureCountAfterFirst = DB::table('features')->count();
        $planCountAfterFirst = DB::table('plans')->count();
        $pivotCountAfterFirst = DB::table('plan_features')->count();

        (new FeatureSeeder)->run();
        (new PlanSeeder)->run();

        $this->assertSame($featureCountAfterFirst, DB::table('features')->count());
        $this->assertSame($planCountAfterFirst, DB::table('plans')->count());
        $this->assertSame($pivotCountAfterFirst, DB::table('plan_features')->count());
    }

    public function test_seeder_rerun_does_not_overwrite_admin_edited_plan_fields(): void
    {
        (new FeatureSeeder)->run();
        (new PlanSeeder)->run();

        // Admin mengubah harga Basic lewat dashboard (simulasi: tulis
        // langsung ke DB, bukan lewat seeder).
        DB::table('plans')->where('slug', 'basic')->update(['price_monthly' => 999999]);

        (new PlanSeeder)->run();

        $priceAfterRerun = DB::table('plans')->where('slug', 'basic')->value('price_monthly');

        // TEMUAN kalau ini gagal: seeder PlanSeeder meng-upsert kolom
        // `price_monthly` setiap run, jadi re-run (mis. saat deploy)
        // akan MENIMPA BALIK harga yang admin ubah dari dashboard.
        // docs/phase2-progress.md menyatakan seeder "bukan daftar final"
        // tapi upsert-nya menulis ulang price_monthly setiap kali —
        // ini kontradiksi yang harus dilaporkan, bukan ditambal di sini.
        $this->assertSame(
            999999,
            $priceAfterRerun,
            'TEMUAN: PlanSeeder menimpa balik price_monthly yang sudah diubah admin saat re-seed/deploy ulang — upsert-nya menulis kolom price_monthly setiap run.'
        );
    }

    /**
     * Tugas qa 2026-12-09 — pembuktian manual bahwa `plan_features`
     * (kolom `value`/`enabled`) tidak ditimpa re-seed, dijadikan test
     * sungguhan. Admin mengubah `gallery_max_photos` entitas Advance
     * dari 30 jadi 7 lewat dashboard (simulasi: tulis langsung ke DB),
     * jalankan seeder ulang, nilai 7 WAJIB bertahan — pola sama dengan
     * `test_seeder_rerun_does_not_overwrite_admin_edited_plan_fields`
     * di atas, tapi untuk tabel pivot bukan tabel `plans`.
     */
    public function test_seeder_rerun_does_not_overwrite_admin_edited_plan_feature_value(): void
    {
        (new FeatureSeeder)->run();
        (new PlanSeeder)->run();

        $advancePlanId = DB::table('plans')->where('slug', 'advance')->value('id');
        $galleryFeatureId = DB::table('features')->where('key', 'gallery_max_photos')->value('id');

        $valueBeforeAdminEdit = DB::table('plan_features')
            ->where('plan_id', $advancePlanId)
            ->where('feature_id', $galleryFeatureId)
            ->value('value');

        $this->assertSame(30, $valueBeforeAdminEdit, 'PlanSeeder mendefinisikan Advance = 30 foto galeri.');

        // Admin mengubah batas galeri Advance lewat dashboard.
        DB::table('plan_features')
            ->where('plan_id', $advancePlanId)
            ->where('feature_id', $galleryFeatureId)
            ->update(['value' => 7]);

        (new PlanSeeder)->run();

        $valueAfterReseed = DB::table('plan_features')
            ->where('plan_id', $advancePlanId)
            ->where('feature_id', $galleryFeatureId)
            ->value('value');

        $this->assertSame(
            7,
            $valueAfterReseed,
            'TEMUAN kalau gagal: PlanSeeder menimpa balik plan_features.value yang sudah diubah admin saat re-seed.'
        );
    }

    public function test_exactly_one_default_plan_after_seed_and_it_is_the_free_priced_one(): void
    {
        (new FeatureSeeder)->run();
        (new PlanSeeder)->run();

        $this->assertSame(1, DB::table('plans')->where('is_default', true)->count());

        $defaultPlan = DB::table('plans')->where('is_default', true)->first();

        $this->assertSame(0, $defaultPlan->price_monthly);
    }

    public function test_deleting_plan_cascades_to_its_plan_features_rows(): void
    {
        $feature = Feature::factory()->create();
        $plan = Plan::factory()->create();

        $plan->features()->attach($feature->id, ['value' => null, 'enabled' => true]);

        $this->assertSame(1, DB::table('plan_features')->where('plan_id', $plan->id)->count());

        $plan->delete();

        $this->assertSame(0, DB::table('plan_features')->where('plan_id', $plan->id)->count());
    }

    public function test_deleting_feature_cascades_to_its_plan_features_rows(): void
    {
        $feature = Feature::factory()->create();
        $plan = Plan::factory()->create();

        $plan->features()->attach($feature->id, ['value' => null, 'enabled' => true]);

        $feature->delete();

        $this->assertSame(0, DB::table('plan_features')->where('feature_id', $feature->id)->count());
    }
}
