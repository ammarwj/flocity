<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Ads\PublicAdResource;
use App\Models\Advertisement;
use App\Models\Entity;
use App\Services\AdvertisementStatsService;
use App\Services\EntityQrCodeService;
use App\Support\AdSlotResolver;
use App\Support\QueryParam;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Slot iklan PUBLIK (docs/phase4-progress.md §0.7). Tanpa token.
 *
 * Slot iklan adalah blok TERPISAH: endpoint direktori dan pencarian
 * tidak pernah memanggil resolver ini (keputusan user 2026-12-17).
 */
class AdController extends Controller
{
    /**
     * GET /api/ads?placement=home|directory|profile[&entity=<slug>]
     *
     * `entity` hanya bermakna untuk `placement=profile`. Slug tak dikenal
     * atau entitas yang belum published menghasilkan daftar KOSONG, bukan
     * 404: endpoint ini tidak boleh jadi penguji "slug ini ada sebagai draft".
     * Setiap elemen membawa `label` — lihat `PublicAdResource`.
     */
    public function index(Request $request, AdSlotResolver $resolver)
    {
        $request->validate([
            'placement' => ['required', 'string', Rule::in(Advertisement::PLACEMENTS)],
            'entity' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $profile = null;

        if ($request->query('placement') === 'profile' && ($slug = QueryParam::string($request, 'entity'))) {
            $profile = Entity::published()->where('slug', $slug)->first();
        }

        return PublicAdResource::collection(
            $resolver->forPlacement((string) $request->query('placement'), $profile)
        );
    }

    /**
     * GET /api/ads/{ulid}/click — catat klik, alihkan 302.
     *
     * NOL URL dari request: tujuan dibaca dari baris iklan. Parameter
     * `?url=`, `?to=`, `?next=` tidak dibaca sama sekali. Hanya iklan
     * yang sedang tayang (`scopeLive`) dihitung kliknya. Iklan `active`
     * yang baru berakhir (`scopeRedirectableAfterEnd`) tetap dialihkan
     * TANPA dihitung; selain itu 404 (termasuk `draft` dan `paused`).
     */
    public function click(Request $request, string $ulid, AdvertisementStatsService $stats, EntityQrCodeService $urls): RedirectResponse
    {
        $ad = Advertisement::query()->live()->where('ulid', $ulid)->with('targetEntity.primaryCategory')->first();
        $counts = $ad !== null;

        $ad ??= Advertisement::query()->redirectableAfterEnd()->where('ulid', $ulid)->with('targetEntity.primaryCategory')->firstOrFail();

        $destination = $ad->targetEntity !== null
            ? $urls->profileUrl($ad->targetEntity)
            : (string) $ad->target_url;

        // HEAD (pratinjau tautan, crawler) dan iklan yang sudah berakhir
        // tidak menghitung klik.
        if ($counts && ! $request->isMethod('HEAD')) {
            $stats->recordClick($ad);
        }

        return redirect()->away($destination, 302, [
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /**
     * POST /api/ads/{ulid}/impression — beacon dari klien saat slot
     * terlihat. 204 tanpa isi. Iklan yang tidak tayang = 404, jadi
     * statistik tidak pernah naik untuk iklan di luar jendela.
     */
    public function impression(string $ulid, AdvertisementStatsService $stats): Response|JsonResponse
    {
        $ad = Advertisement::query()->live()->where('ulid', $ulid)->firstOrFail();

        $stats->recordImpression($ad);

        return response()->noContent();
    }
}
