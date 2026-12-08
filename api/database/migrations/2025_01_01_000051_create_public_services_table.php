<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §7 `public_services` — tidak punya entity_id dan tidak punya
     * pemilik entitas; dikelola langsung administrator Flo City
     * (PRD §5.6). `source` dan `last_verified_at` wajib terisi sebelum
     * `is_published` boleh true — ditegakkan aplikasi, bukan constraint
     * database (ERD §7).
     */
    public function up(): void
    {
        Schema::create('public_services', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('category_id')->constrained('public_service_categories')->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('phone');
            $table->jsonb('alt_phones')->nullable();
            $table->text('address')->nullable();
            $table->foreignId('village_id')->nullable()->constrained('villages')->restrictOnDelete();
            $table->foreignId('district_id')->nullable()->constrained('districts')->restrictOnDelete();
            $table->foreignId('regency_id')->nullable()->constrained('regencies')->restrictOnDelete();
            $table->foreignId('province_id')->nullable()->constrained('provinces')->restrictOnDelete();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->jsonb('operating_hours')->nullable();
            $table->string('source')->nullable();
            $table->timestampTz('last_verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_published')->default(false);
            $table->timestampsTz();
        });

        // ERD §11 — index wajib sebelum data nyata masuk.
        DB::statement('CREATE INDEX public_services_category_published_index ON public_services (category_id, is_published)');
        DB::statement('CREATE INDEX public_services_region_index ON public_services (province_id, regency_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('public_services');
    }
};
