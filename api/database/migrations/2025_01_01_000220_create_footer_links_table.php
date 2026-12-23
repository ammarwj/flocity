<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `footer_links` — media sosial, kontak, dan tautan lain milik Flocity
 * sendiri yang tampil di footer setiap halaman publik. Dikelola admin
 * lewat `/admin/tautan-footer` (izin `footer_links.manage`), jadi
 * mengganti nomor WhatsApp layanan pelanggan tidak butuh deploy.
 *
 * Bukan `platform_settings`: itu satu nilai per key dengan default di
 * kode, sedangkan ini daftar yang panjangnya ditentukan admin.
 *
 * `type` dibatasi CHECK, sama seperti `entity_links`: web memilih ikon
 * dan bentuk tautan dari nilai ini, jadi nilai di luar daftar adalah
 * baris yang tidak bisa dirender siapa pun. Daftarnya hidup juga di
 * `FooterLink::TYPES`; mengubah salah satu berarti mengubah keduanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('footer_links', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('type', 20);
            $table->string('value', 255);
            $table->string('label', 60)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestampsTz();

            // Jalur baca publik adalah SATU query: terbit, terurut.
            $table->index(['is_published', 'sort_order']);
        });

        DB::statement(
            'ALTER TABLE footer_links ADD CONSTRAINT footer_links_type_check '.
            "CHECK (type IN ('instagram','facebook','tiktok','youtube','x','threads','whatsapp','phone','email','address','link'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('footer_links');
    }
};
