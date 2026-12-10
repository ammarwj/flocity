<?php

namespace App\Support;

use App\Models\PublicService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * SATU-SATUNYA penyusun query publik layanan (docs/phase3-progress.md
 * §0.5). SELALU merangkai `PublicService::published()` lebih dulu —
 * `scopePublished()` sengaja tidak memanggil dirinya sendiri di tempat
 * lain (jebakan yang sama seperti `Entity::scopeMatching()`), jadi
 * controller TIDAK PERNAH menyusun query publik sendiri-sendiri.
 *
 * Tidak ada `FeatureResolver`, tidak ada gate paket di sini
 * (docs/phase3-progress.md §0.3) — layanan publik gratis dan tanpa
 * login, PRD §19 poin 3.
 */
class PublicServiceQuery
{
    public static function build(Request $request): Builder
    {
        $query = PublicService::published()->with(['category', 'province', 'regency', 'district', 'village']);

        if ($q = QueryParam::string($request, 'q')) {
            $query->matching($q);
        }

        if ($slug = QueryParam::string($request, 'category')) {
            $query->whereHas('category', fn (Builder $q) => $q->where('slug', $slug));
        }

        /*
         * §0.8 — kategori darurat dibaca dari `is_emergency` (diatur
         * admin), TIDAK PERNAH dari daftar slug hardcode.
         */
        if ($request->boolean('emergency')) {
            $query->whereHas('category', fn (Builder $q) => $q->where('is_emergency', true));
        }

        if ($code = QueryParam::string($request, 'province')) {
            $query->whereHas('province', fn (Builder $q) => $q->where('code', $code));
        }

        if ($code = QueryParam::string($request, 'regency')) {
            $query->whereHas('regency', fn (Builder $q) => $q->where('code', $code));
        }

        if ($code = QueryParam::string($request, 'district')) {
            $query->whereHas('district', fn (Builder $q) => $q->where('code', $code));
        }

        if ($code = QueryParam::string($request, 'village')) {
            $query->whereHas('village', fn (Builder $q) => $q->where('code', $code));
        }

        return $query;
    }
}
