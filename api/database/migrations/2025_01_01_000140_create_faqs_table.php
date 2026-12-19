<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `faqs` — isi section FAQ beranda, dikelola admin (PRD §8.7,
     * CLAUDE.md "daftar paket, harga, kategori, FAQ, dan nomor layanan
     * darurat tidak hardcode"). Tanpa tabel ini section FAQ hanya bisa
     * dibuat dengan mengetik pertanyaannya ke dalam komponen, dan itu
     * berarti mengubah satu kalimat jawaban butuh deploy.
     *
     * Identifier publik `ulid` (PRD §9.2) — tidak ada slug karena FAQ
     * tidak punya URL sendiri; ia selalu dibaca sebagai daftar.
     *
     * `is_published` memisahkan "sedang disusun" dari "sudah tampil":
     * admin menulis jawaban kebijakan refund jauh sebelum kebijakannya
     * berlaku, dan draft yang langsung tampil ke publik adalah jawaban
     * resmi yang belum pernah disetujui siapa pun.
     */
    public function up(): void
    {
        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('question');
            $table->text('answer');
            $table->integer('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestampsTz();

            // Jalur baca publik adalah SATU query: terbit, terurut.
            $table->index(['is_published', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faqs');
    }
};
