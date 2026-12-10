<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §7 (Perubahan 5) — arsip slug lama layanan publik, pola
     * persis `entity_slugs` (CLAUDE.md invarian "slug profil stabil;
     * slug lama tetap hidup", ditarik masuk ke layanan publik karena
     * URL-nya bisa beredar lewat spanduk/WhatsApp/stiker posko, bukan
     * hanya lewat QR Code — docs/phase3-progress.md §0.11).
     *
     * TABEL terpisah, bukan kolom `old_slug` tunggal: satu kolom hanya
     * menyimpan satu generasi, dan layanan yang berganti nama dua kali
     * akan mematikan URL generasi pertama tanpa ada yang tahu.
     *
     * Baris di sini TIDAK PERNAH dihapus.
     */
    public function up(): void
    {
        Schema::create('public_service_slugs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('public_service_id')->constrained('public_services')->cascadeOnDelete();
            $table->string('slug')->unique();
            $table->timestampTz('created_at')->useCurrent();

            $table->index('public_service_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_service_slugs');
    }
};
