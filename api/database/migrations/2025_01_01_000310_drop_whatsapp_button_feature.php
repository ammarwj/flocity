<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tombol WhatsApp gratis untuk semua paket (keputusan user 2026-12-26), jadi
 * bukan lagi manfaat paket. Dibuang di sini karena `FeatureSeeder` tidak
 * pernah menghapus baris.
 */
return new class extends Migration
{
    private const LAMA = 'Galeri, deskripsi lengkap, dan kontak WhatsApp.';

    private const BARU = 'Galeri, deskripsi lengkap, dan formulir kontak.';

    public function up(): void
    {
        $ids = DB::table('features')->where('key', 'whatsapp_button')->pluck('id');
        DB::table('plan_features')->whereIn('feature_id', $ids)->delete();
        DB::table('features')->whereIn('id', $ids)->delete();

        // Hanya kalimat bawaan; yang sudah diubah admin dibiarkan.
        DB::table('plans')->where('description', self::LAMA)->update(['description' => self::BARU, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Tidak dikembalikan: fitur ini tidak pernah punya pembaca di kode.
        DB::table('plans')->where('description', self::BARU)->update(['description' => self::LAMA, 'updated_at' => now()]);
    }
};
