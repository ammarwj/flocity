<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicServiceResource;
use App\Models\PublicServiceSlug;
use App\Support\PublicServiceQuery;
use App\Support\QueryParam;
use Illuminate\Http\Request;

/**
 * Layanan publik (docs/phase3-progress.md Tahap 2) — PUBLIK tanpa
 * token, PRD §19 poin 3. `index`/`show` SELALU lewat
 * `PublicServiceQuery::build()` (satu-satunya penyusun query publik,
 * §0.5) — tidak pernah menyusun `PublicService::published()` sendiri
 * di sini.
 */
class PublicServiceController extends Controller
{
    /**
     * GET /api/public-services — `?q=`, `?category=`, `?emergency=1`,
     * `?province=`, `?regency=`, `?district=`, `?village=`, `?page=`,
     * `?per_page=`.
     */
    public function index(Request $request)
    {
        $services = PublicServiceQuery::build($request)
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(QueryParam::perPage($request));

        return PublicServiceResource::collection($services)->response();
    }

    /**
     * GET /api/public-services/{slugOrUlid} — 404 (BUKAN 403) kalau
     * belum terbit atau tidak dikenal, sama prinsip dengan
     * `DirectoryController::show()` (konteks publik tidak boleh
     * membocorkan bahwa identifier itu terpakai).
     *
     * Menerima SLUG maupun ULID pada parameter yang sama — kontrak
     * Tahap 2: "menerima slug ATAU ulid".
     *
     * Slug yang sudah diarsipkan (§0.11) juga membuka layanan yang
     * benar — fallback ke `public_service_slugs` kalau tidak ketemu
     * lewat slug/ulid aktif. API SENGAJA TIDAK redirect sendiri; ia
     * hanya memberi `canonical_slug` (lewat `PublicServiceResource`)
     * supaya WEB yang memutuskan 308, sama pola dengan profil entitas.
     */
    public function show(Request $request, string $slugOrUlid)
    {
        $service = PublicServiceQuery::build($request)
            ->where(function ($q) use ($slugOrUlid): void {
                $q->where('slug', $slugOrUlid)->orWhere('ulid', $slugOrUlid);
            })
            ->first();

        if (! $service) {
            $archived = PublicServiceSlug::where('slug', $slugOrUlid)->with('publicService')->first();

            if ($archived?->publicService?->is_published) {
                $service = $archived->publicService
                    ->loadMissing(['category', 'province', 'regency', 'district', 'village']);
            }
        }

        if (! $service) {
            abort(404, 'Layanan tidak ditemukan atau belum dipublikasikan.');
        }

        return new PublicServiceResource($service);
    }
}
