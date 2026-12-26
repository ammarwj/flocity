<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FeatureLimitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ads\SaveEntityAdvertisementRequest;
use App\Http\Resources\Ads\EntityAdvertisementResource;
use App\Models\Advertisement;
use App\Models\Advertiser;
use App\Models\AuditLog;
use App\Models\Entity;
use App\Services\AdvertisementImageService;
use App\Services\AdvertisementPublishingService;
use App\Support\FeatureResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Banner sponsor yang dibuat pemilik entitas (`sponsor_banners`, keputusan
 * user 2026-12-26). Banner baru dan perubahan isinya menunggu persetujuan
 * admin; satu-satunya jalan ke `active` tetap `ads.publish`.
 *
 * Jatah paket ditegakkan saat simpan di sini (banner yang belum berakhir) dan
 * saat tayang di `Advertisement::scopeLive()`.
 */
class EntityAdvertisementController extends Controller
{
    public const FEATURE = 'sponsor_banners';

    public function __construct(
        private readonly AdvertisementImageService $images,
        private readonly AdvertisementPublishingService $publishing,
    ) {}

    public function index(string $ulid): JsonResponse
    {
        $entity = $this->editable($ulid);

        return EntityAdvertisementResource::collection($this->owned($entity)->orderByDesc('id')->get())
            ->additional(['meta' => [
                'limit' => FeatureResolver::limit($entity, self::FEATURE),
                'used' => $this->unfinished($entity)->count(),
            ]])->response();
    }

    public function store(SaveEntityAdvertisementRequest $request, string $ulid): JsonResponse
    {
        $entity = $this->editable($ulid);
        // Ditolak sebelum gambarnya dikonversi; diperiksa ulang di balik kunci.
        $this->requireRoom($entity);

        $ad = DB::transaction(function () use ($request, $entity): Advertisement {
            Entity::whereKey($entity->id)->lockForUpdate()->first();
            $this->requireRoom($entity);

            $ad = new Advertisement($request->safe()->only(['title', 'placement']));
            $ad->fill(['starts_at' => $request->startsAt(), 'ends_at' => $request->endsAt()]);
            // Satu pengiklan per entitas: menonaktifkannya di admin menghentikan semua banner entitas itu.
            $ad->advertiser_id = Advertiser::firstOrCreate(['entity_id' => $entity->id], ['name' => $entity->name])->id;
            $ad->owner_entity_id = $entity->id;
            $ad->target_entity_id = $entity->id;
            $ad->save();
            $this->images->replace($ad, $request->file('file'), $request->user());
            $this->audit($request, $ad, 'advertisement.created');

            return $ad;
        });

        return $this->resource($entity, $ad)->response()->setStatusCode(201);
    }

    public function update(SaveEntityAdvertisementRequest $request, string $ulid, string $adUlid): JsonResponse
    {
        $entity = $this->editable($ulid);
        $ad = $this->owned($entity)->where('ulid', $adUlid)->firstOrFail();

        DB::transaction(function () use ($request, $entity, $ad): void {
            Entity::whereKey($entity->id)->lockForUpdate()->first();
            // Memperpanjang banner yang sudah berakhir memakai jatah lagi.
            $this->requireRoom($entity, $ad);

            $ad->fill($request->safe()->only(['title', 'placement']));
            $contentChanged = $ad->isDirty(['title', 'placement']) || $request->hasFile('file');
            $ad->fill(['starts_at' => $request->startsAt(), 'ends_at' => $request->endsAt()])->save();

            if ($request->hasFile('file')) {
                $this->images->replace($ad, $request->file('file'), $request->user());
            }

            // Isi yang berubah harus diperiksa lagi. Banner yang ditolak
            // dianggap dikirim ulang setiap kali disimpan.
            if ($contentChanged || $ad->status === 'rejected') {
                $this->publishing->returnToDraft($ad, $request->user(), 'owner_changed');
            }
            $this->audit($request, $ad, 'advertisement.updated');
        });

        return $this->resource($entity, $ad)->response();
    }

    public function destroy(Request $request, string $ulid, string $adUlid): Response
    {
        $ad = $this->owned($this->editable($ulid))->where('ulid', $adUlid)->firstOrFail();

        $this->images->remove($ad);
        $ad->delete();
        $this->audit($request, $ad, 'advertisement.deleted');

        return response()->noContent();
    }

    private function editable(string $ulid): Entity
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();
        $this->authorize('update', $entity);

        return $entity;
    }

    private function owned(Entity $entity)
    {
        return Advertisement::query()
            ->where('owner_entity_id', $entity->id)
            ->with(['mediaFile', 'advertiser', 'ownerEntity'])
            ->withSum('stats as impressions', 'impressions')
            ->withSum('stats as clicks', 'clicks');
    }

    private function unfinished(Entity $entity)
    {
        return Advertisement::query()->where('owner_entity_id', $entity->id)->where('ends_at', '>', now());
    }

    private function requireRoom(Entity $entity, ?Advertisement $except = null): void
    {
        $limit = FeatureResolver::limit($entity, self::FEATURE);
        $used = $this->unfinished($entity)->when($except, fn ($query) => $query->whereKeyNot($except->id))->count();

        if ($used >= $limit) {
            throw new FeatureLimitException(
                $limit === 0
                    ? 'Paket Anda tidak mencakup banner sponsor. Tingkatkan paket untuk memasangnya.'
                    : "Paket Anda mencakup {$limit} banner sekaligus. Hapus satu, atau tunggu sampai ada yang berakhir.",
                self::FEATURE,
                $limit,
            );
        }
    }

    private function resource(Entity $entity, Advertisement $ad): EntityAdvertisementResource
    {
        return new EntityAdvertisementResource($this->owned($entity)->findOrFail($ad->id));
    }

    private function audit(Request $request, Advertisement $ad, string $action): void
    {
        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: $action,
            subjectType: 'advertisement',
            subjectId: $ad->id,
            changes: ['title' => $ad->title, 'placement' => $ad->placement, 'by' => 'entity'],
        );
    }
}
