<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `entity_pages`: sub halaman profil publik ("Tentang kami", "Fasilitas"),
 * fitur paket `subpages`. `body` teks biasa, BUKAN HTML: baris kosong
 * memisahkan paragraf, dan web merendernya sebagai teks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entity_pages', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->rawColumn('slug', 'CITEXT');
            $table->string('title', 60);
            $table->text('body');
            $table->foreignId('media_file_id')->nullable()->constrained('media_files')->nullOnDelete();
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();

            $table->unique(['entity_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_pages');
    }
};
