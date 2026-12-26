<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `entity_pages.body` berubah dari teks biasa menjadi HTML hasil sanitasi,
 * karena isinya kini ditulis lewat text editor. Baris lama diubah di sini
 * supaya pembacanya tidak perlu mengenal dua bentuk.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('entity_pages')->get(['id', 'body']) as $page) {
            // Sudah HTML (migration dijalankan ulang): biarkan.
            if (preg_match('/^\s*<(p|h2|ul|ol)>/', $page->body)) {
                continue;
            }

            $paragraphs = preg_split('/\R[^\S\r\n]*\R/u', trim($page->body)) ?: [];
            $html = collect($paragraphs)
                ->map(fn (string $text) => trim($text))
                ->filter()
                ->map(fn (string $text) => '<p>'.preg_replace('/\R/u', '<br />', e($text)).'</p>')
                ->implode('');

            DB::table('entity_pages')->where('id', $page->id)->update(['body' => $html]);
        }
    }

    /** Tidak dikembalikan: format teksnya hilang, dan HTML-nya tetap terbaca. */
    public function down(): void {}
};
