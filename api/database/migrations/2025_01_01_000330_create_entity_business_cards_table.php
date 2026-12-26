<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `entity_business_cards`: satu kartu nama per entitas (fitur paket
 * `business_card`). `design` salah satu template Flocity, atau `custom`
 * (gambar unggahan sebagai latar). `fields` berisi isian per kunci di
 * `App\Support\BusinessCardFields`: teks, tampil atau tidak, letak, ukuran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entity_business_cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entity_id')->unique()->constrained('entities')->cascadeOnDelete();
            $table->foreignId('media_file_id')->nullable()->constrained('media_files')->nullOnDelete();
            $table->string('design', 20);
            $table->string('text_color', 7);
            $table->jsonb('fields');
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE entity_business_cards ADD CONSTRAINT entity_business_cards_design_check CHECK (design IN ('terang', 'blok', 'nusantara', 'custom'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_business_cards');
    }
};
