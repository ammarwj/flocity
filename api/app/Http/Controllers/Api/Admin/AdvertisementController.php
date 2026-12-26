<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ads\AdvertisementStatsRequest;
use App\Http\Requests\Ads\StoreAdvertisementImageRequest;
use App\Http\Requests\Ads\StoreAdvertisementRequest;
use App\Http\Resources\Ads\AdvertisementResource;
use App\Models\Advertisement;
use App\Models\Advertiser;
use App\Models\AuditLog;
use App\Services\AdvertisementImageService;
use App\Services\AdvertisementPublishingService;
use App\Support\DisplayTime;
use App\Support\QueryParam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Iklan, dikelola admin platform manual (docs/phase4-progress.md
 * §0.0b). Gerbang pertama di route: `auth:api` + `platform.staff`
 * (`EnsurePlatformStaff`). Gerbang kedua: `AdvertisementPolicy` —
 * `create/update/delete/stats` -> `ads.manage`, `publish/pause` ->
 * `ads.publish`. `status` tidak pernah ditulis dari sini kecuali lewat
 * `AdvertisementPublishingService`.
 *
 * Nol penagihan: tidak ada Invoice/Payment/Midtrans di modul ini
 * (`AdvertisementNoMoneyPathTest` memindainya).
 */
class AdvertisementController extends Controller
{
    private const WITH = ['advertiser', 'mediaFile', 'targetEntity', 'ownerEntity'];

    public function index(Request $request)
    {
        $this->authorize('viewAny', Advertisement::class);

        $query = Advertisement::query()->with(self::WITH);

        if ($status = QueryParam::string($request, 'status')) {
            // `review` bukan status tersimpan: banner pemilik yang menunggu diperiksa.
            $status === 'review' ? $this->awaitingReview($query) : $query->where('status', $status);
        }

        if ($placement = QueryParam::string($request, 'placement')) {
            $query->where('placement', $placement);
        }

        if ($advertiser = QueryParam::string($request, 'advertiser')) {
            $query->whereHas('advertiser', fn ($q) => $q->where('ulid', $advertiser));
        }

        return AdvertisementResource::collection($query->orderByDesc('id')->paginate(20))
            ->additional(['meta' => ['awaiting_review' => $this->awaitingReview(Advertisement::query())->count()]]);
    }

    private function awaitingReview(Builder $query): Builder
    {
        return $query->whereNotNull('owner_entity_id')->where('status', 'draft')->where('ends_at', '>', now());
    }

    public function store(StoreAdvertisementRequest $request)
    {
        $this->authorize('create', Advertisement::class);

        $ad = new Advertisement($request->safe()->only(['title', 'target_url', 'placement', 'starts_at', 'ends_at']));
        $ad->advertiser_id = Advertiser::where('ulid', $request->validated('advertiser'))->value('id');
        $ad->target_entity_id = $request->targetEntity()?->id;
        $ad->save();

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'advertisement.created',
            subjectType: 'advertisement',
            subjectId: $ad->id,
            changes: ['title' => $ad->title, 'placement' => $ad->placement],
        );

        return (new AdvertisementResource($ad->refresh()->load(self::WITH)))->response()->setStatusCode(201);
    }

    public function show(Advertisement $advertisement)
    {
        $this->authorize('view', $advertisement);

        return new AdvertisementResource($advertisement->load(self::WITH));
    }

    public function update(StoreAdvertisementRequest $request, Advertisement $advertisement, AdvertisementPublishingService $publishing)
    {
        $this->authorize('update', $advertisement);

        $ad = $advertisement;
        $ad->fill($request->safe()->only(['title', 'placement', 'starts_at', 'ends_at']));

        if ($request->has('advertiser')) {
            $ad->advertiser_id = Advertiser::where('ulid', $request->validated('advertiser'))->value('id');
        }

        // Mengganti tujuan menghapus tujuan lainnya: tepat satu.
        if (filled($request->input('target_url'))) {
            $ad->target_url = $request->validated('target_url');
            $ad->target_entity_id = null;
        } elseif (filled($request->input('target_entity'))) {
            $ad->target_url = null;
            $ad->target_entity_id = $request->targetEntity()?->id;
        }

        // Konten yang sudah disetujui penerbit: berubah = persetujuan gugur.
        $contentChanged = $ad->isDirty(['title', 'placement', 'target_url', 'target_entity_id']);
        $changed = array_diff(array_keys($ad->getDirty()), ['updated_at']);

        DB::transaction(function () use ($ad, $contentChanged, $publishing, $request): void {
            $ad->save();

            if ($contentChanged && $ad->status === 'active') {
                $publishing->returnToDraft($ad, $request->user(), 'content_changed');
            }
        });

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'advertisement.updated',
            subjectType: 'advertisement',
            subjectId: $ad->id,
            changes: ['fields' => array_values($changed)],
        );

        return new AdvertisementResource($ad->refresh()->load(self::WITH));
    }

    /**
     * POST /api/admin/advertisements/{ulid}/image — banner, WebP hasil
     * konversi server. Mengganti banner iklan `active` mencabut
     * persetujuan penerbit (kembali `draft`), alasan sama dengan `update()`.
     */
    public function image(
        StoreAdvertisementImageRequest $request,
        Advertisement $advertisement,
        AdvertisementImageService $images,
        AdvertisementPublishingService $publishing,
    ) {
        $this->authorize('update', $advertisement);

        $images->replace($advertisement, $request->file('file'), $request->user());

        if ($advertisement->status === 'active') {
            $publishing->returnToDraft($advertisement, $request->user(), 'image_changed');
        }

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'advertisement.image_replaced',
            subjectType: 'advertisement',
            subjectId: $advertisement->id,
        );

        return new AdvertisementResource($advertisement->refresh()->load(self::WITH));
    }

    /**
     * Soft delete + objek banner di R2 ikut dihapus.
     */
    public function destroy(Request $request, Advertisement $advertisement, AdvertisementImageService $images)
    {
        $this->authorize('delete', $advertisement);

        $images->remove($advertisement);
        $advertisement->delete();

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'advertisement.deleted',
            subjectType: 'advertisement',
            subjectId: $advertisement->id,
            changes: ['title' => $advertisement->title],
        );

        return response()->noContent();
    }

    public function publish(Request $request, Advertisement $advertisement, AdvertisementPublishingService $publishing)
    {
        $this->authorize('publish', $advertisement);

        $publishing->publish($advertisement, $request->user());

        return new AdvertisementResource($advertisement->refresh()->load(self::WITH));
    }

    public function reject(Request $request, Advertisement $advertisement, AdvertisementPublishingService $publishing)
    {
        $this->authorize('publish', $advertisement);

        $note = $request->validate(
            ['reason' => ['required', 'string', 'max:300']],
            ['reason.required' => 'Alasan wajib diisi.', 'reason.max' => 'Alasan maksimal 300 karakter.'],
        )['reason'];

        $publishing->reject($advertisement, $request->user(), $note);

        return new AdvertisementResource($advertisement->refresh()->load(self::WITH));
    }

    public function pause(Request $request, Advertisement $advertisement, AdvertisementPublishingService $publishing)
    {
        $this->authorize('pause', $advertisement);

        $publishing->pause($advertisement, $request->user());

        return new AdvertisementResource($advertisement->refresh()->load(self::WITH));
    }

    /**
     * GET /api/admin/advertisements/{ulid}/stats?from=&to= — baris
     * harian dari `advertisement_stats` + total. Default 30 hari
     * terakhir; rentang maksimum 366 hari.
     */
    public function stats(AdvertisementStatsRequest $request, Advertisement $advertisement)
    {
        $this->authorize('stats', $advertisement);

        $to = $request->validated('to') ?? DisplayTime::today()->toDateString();
        $from = $request->validated('from') ?? DisplayTime::today()->subDays(29)->toDateString();

        if (strtotime($to) - strtotime($from) > 366 * 86400) {
            $from = date('Y-m-d', strtotime($to) - 366 * 86400);
        }

        $days = $advertisement->stats()
            ->whereBetween('date', [$from, $to])
            ->orderBy('date')
            ->get(['date', 'impressions', 'clicks']);

        return response()->json(['data' => [
            'from' => $from,
            'to' => $to,
            'totals' => [
                'impressions' => (int) $days->sum('impressions'),
                'clicks' => (int) $days->sum('clicks'),
            ],
            'days' => $days->map(fn ($d) => [
                'date' => $d->date->format('Y-m-d'),
                'impressions' => $d->impressions,
                'clicks' => $d->clicks,
            ])->values(),
        ]]);
    }
}
