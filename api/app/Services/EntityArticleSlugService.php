<?php

namespace App\Services;

use App\Models\EntityArticle;
use Illuminate\Support\Str;

/**
 * PENJAWAB TUNGGAL untuk "apa slug artikel ini". Dipakai HANYA dari
 * `EntityArticleController::store()`, SEKALI, saat artikel (draft)
 * dibuat — slug artikel TIDAK PERNAH dibuat ulang atau diubah
 * sesudahnya (docs/phase4-progress.md §0.4), berbeda sengaja dari
 * `EntitySlugService` (slug entitas bisa berubah + diarsipkan).
 *
 * Alasan bedanya ditulis di §0.4: URL artikel beredar di WhatsApp dan
 * media sosial dan wajib stabil; mengubahnya tiap judul diedit akan
 * mematikan tautan yang sudah dibagikan. Mengubah judul TIDAK
 * mengubah slug — kontrak ini ditegakkan di `EntityArticle::$fillable`
 * (slug tidak ada di sana) dan di controller (slug tidak pernah
 * dikirim ulang ke `update()`), bukan di sini.
 *
 * Keunikan slug SCOPED PER ENTITAS (`UNIQUE (entity_id, slug)`,
 * migration), bukan global — dua entitas berbeda boleh punya artikel
 * ber-slug sama, persis seperti `CategorySeeder` memakai `Str::slug()`
 * tanpa menambah dependency slugifier pihak ketiga (CLAUDE.md "Jangan
 * bangun dari nol" langkah 2).
 */
class EntityArticleSlugService
{
    public function unique(string $source, int $entityId): string
    {
        $base = Str::slug($source);

        if ($base === '') {
            $base = 'artikel';
        }

        $candidate = $base;
        $suffix = 2;

        while ($this->isTaken($candidate, $entityId)) {
            $candidate = "{$base}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }

    private function isTaken(string $candidate, int $entityId): bool
    {
        // withTrashed(): artikel yang di-soft-delete tetap "memakai"
        // slug-nya — slug yang pernah hidup tidak dipakai ulang untuk
        // artikel baru di entitas yang sama, supaya tautan lama yang
        // mungkin masih beredar tidak tiba-tiba membuka artikel yang
        // berbeda kalau artikelnya dipulihkan (restore).
        return EntityArticle::withTrashed()
            ->where('entity_id', $entityId)
            ->where('slug', $candidate)
            ->exists();
    }
}
