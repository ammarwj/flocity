<?php

namespace App\Support;

use App\Models\Entity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * PENJAWAB TUNGGAL untuk "dari koleksi ini, berapa baris yang tampil ke
 * publik untuk entitas ini" (docs/phase4-progress.md §0.2). Phase 1
 * punya satu pemotongan (`EntityPublicResource` galeri lewat `->take()`
 * langsung); Phase 4 menambah katalog, artikel, dan formulir — empat
 * `->take()` tersebar di beberapa Resource adalah empat pembaca satu
 * aturan, dan selisihnya tidak terlihat sampai ada yang mengeluh. Semua
 * pemotongan tampilan publik akibat batas paket memanggil kelas ini,
 * tidak ada yang menulis `->take(FeatureResolver::limit(...))` sendiri.
 *
 * Nama sengaja sejajar `FeatureResolver`/`PermissionResolver`: satu
 * kelas, satu pertanyaan.
 *
 * KONTRAK:
 * - Limit dibaca dari `FeatureResolver::limit($entity, $featureKey)` —
 *   TIDAK ADA resolver batas kedua di sini.
 * - Urutan potong DETERMINISTIK: `sort_order` lalu `id` sebagai
 *   tie-break. Tanpa tie-break, dua baris ber-`sort_order` sama
 *   berpindah urutan tiap request dan "baris ke-N yang hilang" jadi
 *   baris yang berbeda-beda tiap kali diminta.
 * - Limit 0 → nol baris. Limit >= jumlah baris → semua baris tampil,
 *   tanpa error.
 * - TIDAK PERNAH menjalankan `DELETE` apa pun. Downgrade menyembunyikan
 *   dari tampilan publik, tidak menghapus (CLAUDE.md, PRD §2.2 aturan 9,
 *   §7.4 poin 5) — kelas ini hanya memotong apa yang SUDAH di-load atau
 *   menambahkan `LIMIT` ke query baca, baik Eloquent Collection maupun
 *   Builder/Relation yang diterima tidak pernah dipanggil method tulis.
 *
 * Menerima `Entity`, TIDAK PERNAH `User` — sama seperti `FeatureResolver`,
 * langganan dan batasnya milik entitas, bukan akun.
 */
class PlanVisibleSlice
{
    /**
     * @param  Collection<int, object>|Builder|Relation  $items  koleksi yang SUDAH di-load (tiap item punya kolom yang disebut `$orderBy`), atau query belum dieksekusi
     * @param  array<string, string>  $orderBy  kolom urut → arah ('asc'/'desc'), dalam urutan prioritas. Default `sort_order` lalu `id` (galeri/katalog). Phase 4 Tahap 3 menambah pemanggil ber-urutan BEDA (artikel: `published_at` terbaru dulu — tabel itu tidak punya `sort_order`), jadi parameter ini DITAMBAHKAN di sini, bukan di-hardcode ulang per pemanggil. Default lama dipertahankan persis supaya pemanggil yang sudah ada (galeri, katalog) tidak berubah perilaku.
     */
    public static function take(
        Collection|Builder|Relation $items,
        Entity $entity,
        string $featureKey,
        array $orderBy = ['sort_order' => 'asc', 'id' => 'asc'],
    ): Collection {
        $limit = max(0, FeatureResolver::limit($entity, $featureKey));

        if ($items instanceof Builder || $items instanceof Relation) {
            foreach ($orderBy as $column => $direction) {
                $items = $items->orderBy($column, $direction);
            }

            $result = $items->limit($limit)->get();

            return $result instanceof EloquentCollection ? $result : collect($result);
        }

        $pairs = [];
        foreach ($orderBy as $column => $direction) {
            $pairs[] = [$column, $direction];
        }

        return $items
            ->sortBy($pairs)
            ->take($limit)
            ->values();
    }
}
