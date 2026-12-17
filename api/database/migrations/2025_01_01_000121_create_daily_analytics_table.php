<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 4 Tahap 6 — agregat harian per entitas (ERD perubahan 7).
     * Disimpan SELAMANYA (§0.0c): agregat, nol data pribadi. Dashboard
     * membaca tabel ini, tidak pernah `profile_events`. Satu-satunya
     * penulis: `DailyAnalyticsAggregator` (upsert, idempotent).
     */
    public function up(): void
    {
        Schema::create('daily_analytics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->date('date');
            $table->bigInteger('views')->default(0);
            $table->bigInteger('unique_visitors')->default(0);
            $table->bigInteger('whatsapp_clicks')->default(0);
            $table->bigInteger('phone_clicks')->default(0);
            $table->bigInteger('location_clicks')->default(0);
            $table->bigInteger('catalog_clicks')->default(0);
            $table->bigInteger('article_clicks')->default(0);
            $table->bigInteger('form_submits')->default(0);
            $table->bigInteger('qr_downloads')->default(0);
            $table->timestampsTz();

            $table->unique(['entity_id', 'date']);
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_analytics');
    }
};
