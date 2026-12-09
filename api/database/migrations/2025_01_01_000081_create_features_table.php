<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §5 `features`. `key` adalah satu-satunya hal yang kode kenal —
     * `FeatureResolver` (Tahap 2) membaca `key`, tidak pernah `name`.
     * Enum `TEXT` + `CHECK`, bukan tipe ENUM PostgreSQL (konvensi ERD).
     */
    public function up(): void
    {
        Schema::create('features', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('key')->unique();
            $table->string('name');
            $table->string('type');
            $table->string('unit')->nullable();
            $table->timestampsTz();
        });

        DB::statement(
            'ALTER TABLE features ADD CONSTRAINT features_type_check '.
            "CHECK (type IN ('boolean','limit'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('features');
    }
};
