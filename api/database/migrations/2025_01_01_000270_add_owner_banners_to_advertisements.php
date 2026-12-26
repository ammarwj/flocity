<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Banner sponsor yang dibuat pemilik entitas (keputusan user 2026-12-26).
 * `owner_entity_id` terisi = milik entitas itu, dihitung ke jatah paketnya;
 * NULL = iklan admin. `rejected` + `review_note` = hasil pemeriksaan admin.
 *
 * Jatah paket ikut ditulis di sini: `PlanSeeder` tidak dijalankan ulang di
 * database yang sudah terisi. Database kosong diisi seeder-nya.
 */
return new class extends Migration
{
    private const JATAH = ['advance' => 1, 'premium' => 3];

    public function up(): void
    {
        Schema::table('advertisements', function (Blueprint $table): void {
            $table->foreignId('owner_entity_id')->nullable()->index()->constrained('entities')->cascadeOnDelete();
            $table->string('review_note', 300)->nullable();
        });

        $this->statuses("'draft','active','paused','rejected'");

        $plans = DB::table('plans')->whereIn('slug', array_keys(self::JATAH))->pluck('id', 'slug');
        if ($plans->isEmpty()) {
            return;
        }

        $stamps = ['created_at' => now(), 'updated_at' => now()];
        DB::table('features')->insertOrIgnore([
            'ulid' => (string) Str::ulid(), 'key' => 'sponsor_banners', 'name' => 'Banner sponsor',
            'type' => 'limit', 'unit' => 'banner',
        ] + $stamps);
        $feature = DB::table('features')->where('key', 'sponsor_banners')->value('id');

        foreach ($plans as $slug => $plan) {
            DB::table('plan_features')->insertOrIgnore([
                'plan_id' => $plan, 'feature_id' => $feature, 'value' => self::JATAH[$slug], 'enabled' => true,
            ] + $stamps);
        }
    }

    public function down(): void
    {
        $feature = DB::table('features')->where('key', 'sponsor_banners')->value('id');
        DB::table('plan_features')->where('feature_id', $feature)->delete();
        DB::table('features')->where('id', $feature)->delete();

        DB::table('advertisements')->where('status', 'rejected')->update(['status' => 'draft']);
        $this->statuses("'draft','active','paused'");

        Schema::table('advertisements', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('owner_entity_id');
            $table->dropColumn('review_note');
        });
    }

    private function statuses(string $list): void
    {
        DB::statement('ALTER TABLE advertisements DROP CONSTRAINT advertisements_status_check');
        DB::statement("ALTER TABLE advertisements ADD CONSTRAINT advertisements_status_check CHECK (status IN ({$list}))");
    }
};
