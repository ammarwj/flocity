<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agregat harian, bukan satu baris per impresi (ERD §8). Penulis
     * tunggal: `AdvertisementStatsService` lewat INSERT ... ON CONFLICT
     * DO UPDATE — tidak pernah baca-lalu-tulis.
     */
    public function up(): void
    {
        Schema::create('advertisement_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advertisement_id')->constrained('advertisements')->cascadeOnDelete();
            $table->date('date');
            $table->bigInteger('impressions')->default(0);
            $table->bigInteger('clicks')->default(0);

            $table->unique(['advertisement_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advertisement_stats');
    }
};
