<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Artikel lama yang diketik tanpa `<p>` tampil menyatu jadi satu paragraf, dan
 * text editor akan menyimpannya begitu. Baris kosong di sini menjadi paragraf.
 * Isinya sudah disanitasi, jadi tidak di-escape lagi. Yang sudah punya tag
 * blok tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('entity_articles')->select(['id', 'body'])->lazyById() as $article) {
            if (preg_match('/<(p|h[2-4]|ul|ol|blockquote)\b/i', $article->body)) {
                continue;
            }

            $html = collect(preg_split('/\R[^\S\r\n]*\R/u', trim($article->body)) ?: [])
                ->map(fn (string $text) => trim($text))
                ->filter()
                ->map(fn (string $text) => '<p>'.preg_replace('/(?<!<br \/>)\R/u', '<br />', $text).'</p>')
                ->implode('');

            if ($html !== '') {
                DB::table('entity_articles')->where('id', $article->id)->update(['body' => $html]);
            }
        }
    }

    /** Tidak dikembalikan: hasilnya HTML yang sah untuk kode lama juga. */
    public function down(): void {}
};
