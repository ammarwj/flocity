<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §5 `plans`. Paket, harga, fitur dikelola admin lewat dashboard
     * (CLAUDE.md invarian "tidak ada nama paket di dalam kode") — kode
     * hanya mengenal `plans.is_default` dan `features.key`, tidak pernah
     * `slug`/`name`.
     *
     * `is_default` + partial unique index: jawaban "paket mana yang
     * dipakai entitas tanpa baris `subscriptions`" (docs/phase2-progress.md
     * §0.3). Tepat satu baris boleh `true`.
     *
     * `ulid`: paket muncul di URL admin dan body checkout (konvensi ERD
     * — identifier publik ULID, PK BIGINT tidak bocor ke API).
     */
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->bigInteger('price_monthly');
            $table->bigInteger('price_yearly')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
        });

        // Partial unique index — tepat satu paket default (docs/phase2-progress.md §0.3).
        DB::statement('CREATE UNIQUE INDEX plans_is_default_unique ON plans (is_default) WHERE is_default');
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
