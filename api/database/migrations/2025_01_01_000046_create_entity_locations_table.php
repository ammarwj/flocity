<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §3 `entity_locations` — denormalisasi disengaja: keempat level
     * wilayah disimpan sekaligus meski bisa diturunkan dari village_id.
     * Filter direktori per provinsi/kabupaten adalah query tersering
     * (PRD §5.3). UNIQUE(entity_id) untuk sekarang: satu entitas satu
     * lokasi utama. Multi-lokasi Phase 5 (ERD §14 poin 4) melepas
     * constraint ini.
     */
    public function up(): void
    {
        Schema::create('entity_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->unique()->constrained('entities')->cascadeOnDelete();
            $table->text('address')->nullable();
            $table->foreignId('village_id')->nullable()->constrained('villages')->restrictOnDelete();
            $table->foreignId('district_id')->nullable()->constrained('districts')->restrictOnDelete();
            $table->foreignId('regency_id')->nullable()->constrained('regencies')->restrictOnDelete();
            $table->foreignId('province_id')->nullable()->constrained('provinces')->restrictOnDelete();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_primary')->default(true);
            $table->timestampsTz();
        });

        DB::statement('CREATE INDEX entity_locations_region_index ON entity_locations (province_id, regency_id, district_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_locations');
    }
};
