<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * `faqs` — lima pertanyaan awal, diambil dari `referensi/landing-page.html`
 * (mockup yang sudah disetujui). Isinya menjawab lima janji produk yang
 * paling sering ditanyakan dan semuanya terikat prinsip PRD §19: profil
 * gratis selamanya (poin 2), satu akun banyak entitas (poin 6), downgrade
 * menyembunyikan bukan menghapus (§2.2 aturan 9), Verified tidak bisa
 * dibeli (§8.4), layanan publik gratis tanpa login (poin 3).
 *
 * IDEMPOTENSI berbeda dari `CategorySeeder`: FAQ tidak punya kunci alami
 * yang stabil. `question` justru kolom yang paling mungkin diubah admin —
 * meng-upsert dengan kunci itu akan membuat setiap perbaikan kalimat
 * pertanyaan muncul sebagai baris KEDUA pada re-seed berikutnya, dan
 * beranda akan menampilkan pertanyaan yang sama dua kali dengan jawaban
 * berbeda. Jadi seeder ini hanya mengisi tabel yang masih KOSONG: ia aman
 * dijalankan berulang kali, dan tidak pernah melawan tulisan admin.
 *
 * Konsekuensi yang diterima sadar: kalau admin menghapus SELURUH FAQ,
 * re-seed akan mengembalikan kelimanya. Menyembunyikan tanpa menghidupkan
 * kembali adalah `is_published = false`, bukan hapus.
 *
 * DB::table(), bukan Model.
 */
class FaqSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('faqs')->exists()) {
            return;
        }

        $now = now();

        $faqs = [
            [
                'question' => 'Apakah membuat profil benar-benar gratis?',
                'answer' => 'Ya. Profil dasar gratis selamanya dan tetap bisa ditemukan lewat pencarian.',
            ],
            [
                'question' => 'Apakah satu akun bisa mengelola banyak entitas?',
                'answer' => 'Bisa. Anda dapat berpindah antar entitas dari dashboard tanpa login ulang.',
            ],
            [
                'question' => 'Bagaimana jika langganan saya berakhir?',
                'answer' => 'Profil kembali ke paket Free dan data Anda tetap tersimpan. Foto dan isi yang melebihi batas paket Free disembunyikan dari profil publik, bukan dihapus, dan muncul lagi begitu Anda berlangganan kembali.',
            ],
            [
                'question' => 'Apakah status Terverifikasi bisa dibeli?',
                'answer' => 'Tidak. Verifikasi dilakukan tim kami lewat pemeriksaan dokumen, bukan karena paket. Berlangganan Premium tidak mengubah status verifikasi entitas Anda.',
            ],
            [
                'question' => 'Apakah informasi layanan darurat gratis?',
                'answer' => 'Ya, semua layanan publik dapat diakses tanpa biaya dan tanpa login.',
            ],
        ];

        $rows = [];

        foreach ($faqs as $index => $faq) {
            $rows[] = [
                'ulid' => (string) Str::ulid(),
                'question' => $faq['question'],
                'answer' => $faq['answer'],
                'sort_order' => $index + 1,
                'is_published' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('faqs')->insert($rows);
    }
}
