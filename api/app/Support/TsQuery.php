<?php

namespace App\Support;

/**
 * Sanitizer BERSAMA untuk input `to_tsquery` bebas dari pengguna —
 * dipindahkan dari `Entity::toTsQuery()` (docs/phase3-progress.md §0.6)
 * supaya `PublicService` memakai pemilik yang sama, bukan salinan
 * kedua. Satu pemilik, dua pemakai: `Entity::scopeMatching()` dan
 * `PublicService::scopeMatching()`.
 *
 * Alasan bentuknya daftar-putih, bukan daftar-hitam: daftar-hitam
 * karakter operator TIDAK cukup — `'` dan `<` (lexeme berkutip,
 * operator jarak `<->`) tetap lolos dan membuat `to_tsquery` melempar
 * syntax error, yang jadi 500 berisi SQL mentah. Terbukti lewat
 * `GET /api/directory?q='` (2026-12-09). Daftar-putih: tiap kata
 * disaring jadi huruf/angka/garis bawah saja, apa pun yang diketik
 * pengguna.
 */
class TsQuery
{
    /**
     * Ubah input pengguna bebas jadi query `to_tsquery` yang aman:
     * setiap kata digabung `&` (AND), karakter yang bisa diartikan
     * operator tsquery dibuang.
     */
    public static function toTsQuery(string $term): string
    {
        $words = preg_split('/\s+/', trim($term)) ?: [];
        $words = array_map(fn ($w) => preg_replace('/[^\p{L}\p{N}_]+/u', '', $w) ?? '', $words);
        $words = array_values(array_filter($words, fn ($w) => $w !== ''));

        if ($words === []) {
            return '';
        }

        return implode(' & ', array_map(fn ($w) => $w.':*', $words));
    }
}
