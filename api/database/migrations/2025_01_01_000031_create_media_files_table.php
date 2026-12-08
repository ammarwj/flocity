<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §10 `media_files` — semua berkas (R2) melalui tabel ini.
     * `mime` adalah hasil deteksi SESUDAH konversi: selalu `image/webp`
     * untuk gambar, karena berkas asli tidak disimpan
     * (CLAUDE.md invarian "gambar masuk sebagai WebP terkompresi").
     */
    public function up(): void
    {
        Schema::create('media_files', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('disk')->default('r2');
            $table->string('path');
            $table->string('mime');
            $table->unsignedBigInteger('size_bytes');
            $table->integer('width')->nullable();
            $table->integer('height')->nullable();
            $table->string('checksum');
            $table->foreignId('uploaded_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_files');
    }
};
