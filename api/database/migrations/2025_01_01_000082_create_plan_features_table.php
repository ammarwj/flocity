<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §5 `plan_features`. Tabel inilah yang membuat
     * `if ($plan->name === 'premium')` tidak pernah perlu ditulis — kode
     * bertanya `plan_features.value`/`enabled` lewat `key`, admin mengubah
     * batas lewat dashboard tanpa deploy (PRD §2.2 aturan 4, §9.2 aturan 12).
     *
     * PK gabungan per ERD §5; `value` nullable untuk fitur boolean,
     * `enabled` dipakai untuk fitur boolean (limit selalu `enabled = true`
     * saat `value` terisi — ditegakkan di PlanConfigurationService Tahap 3,
     * bukan di skema).
     */
    public function up(): void
    {
        Schema::create('plan_features', function (Blueprint $table) {
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->foreignId('feature_id')->constrained('features')->cascadeOnDelete();
            $table->bigInteger('value')->nullable();
            $table->boolean('enabled')->default(false);
            $table->timestampsTz();

            $table->primary(['plan_id', 'feature_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_features');
    }
};
