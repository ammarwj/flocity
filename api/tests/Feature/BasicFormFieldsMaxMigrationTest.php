<?php

namespace Tests\Feature;

use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFormFixtures;
use Tests\TestCase;

/**
 * Migration `…_000133_drop_basic_form_fields_max` (keputusan user
 * 2026-12-17, §0.0g).
 *
 * Yang diuji BUKAN "Basic tidak punya `form_fields_max`" — assert itu
 * hijau juga kalau migration-nya tidak pernah ada, karena `PlanSeeder`
 * sudah tidak menuliskannya. Yang diuji adalah migration-nya BEKERJA
 * pada database yang TERLANJUR punya baris itu: itulah satu-satunya
 * keadaan yang jadi alasan migration ini ditulis (dev sudah ter-seed,
 * dan `upsert` tidak pernah menghapus).
 *
 * Pembandingnya paket lain: `advance` dan `premium` memang memakai
 * `form_fields_max`, dan migration yang menghapus terlalu banyak akan
 * mematikan batas isian di dua paket berbayar tanpa gejala yang
 * terlihat sampai ada yang membuat formulir ke-11.
 */
class BasicFormFieldsMaxMigrationTest extends TestCase
{
    use BuildsFormFixtures;
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2025_01_01_000133_drop_basic_form_fields_max.php');
    }

    private function valueFor(string $planSlug): ?int
    {
        $value = DB::table('plan_features')
            ->join('plans', 'plans.id', '=', 'plan_features.plan_id')
            ->join('features', 'features.id', '=', 'plan_features.feature_id')
            ->where('plans.slug', $planSlug)
            ->where('features.key', 'form_fields_max')
            ->value('plan_features.value');

        return $value === null ? null : (int) $value;
    }

    private function reinstateBasicRow(): void
    {
        $this->migration()->down();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
        (new PlanSeeder)->run();
    }

    public function test_migration_removes_the_stale_basic_row_that_a_seeded_database_still_holds(): void
    {
        // Keadaan database dev hari ini: baris Basic masih hidup karena
        // ia ter-seed sebelum keputusan 2026-12-17.
        $this->reinstateBasicRow();
        $this->assertSame(5, $this->valueFor('basic'), 'prasyarat: baris basi harus ada sebelum migration dijalankan');

        $this->migration()->up();

        $this->assertNull($this->valueFor('basic'));
    }

    public function test_migration_does_not_touch_the_paid_plans_that_actually_read_the_limit(): void
    {
        $this->reinstateBasicRow();
        $advanceBefore = $this->valueFor('advance');
        $premiumBefore = $this->valueFor('premium');

        $this->assertNotNull($advanceBefore, 'prasyarat: paket berbayar memang memakai form_fields_max');
        $this->assertNotNull($premiumBefore);

        $this->migration()->up();

        $this->assertSame($advanceBefore, $this->valueFor('advance'));
        $this->assertSame($premiumBefore, $this->valueFor('premium'));
    }

    public function test_migration_is_idempotent_on_a_database_that_never_had_the_row(): void
    {
        $this->assertNull($this->valueFor('basic'), 'prasyarat: migrate+seed terbaru sudah tidak menulis baris itu');

        $this->migration()->up();
        $this->migration()->up();

        $this->assertNull($this->valueFor('basic'));
        $this->assertNotNull($this->valueFor('premium'));
    }
}
