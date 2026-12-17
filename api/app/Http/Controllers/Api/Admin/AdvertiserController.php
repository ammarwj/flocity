<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ads\StoreAdvertiserRequest;
use App\Http\Resources\Ads\AdvertiserResource;
use App\Models\Advertiser;
use App\Models\AuditLog;
use App\Models\Entity;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Pengiklan (docs/phase4-progress.md Tahap 7). Gerbang: `auth:api` +
 * `platform.staff` di route, lalu `AdvertiserPolicy` (`ads.manage`).
 * Nol penagihan: tidak ada harga/invoice di pengiklan.
 */
class AdvertiserController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Advertiser::class);

        return AdvertiserResource::collection(
            Advertiser::query()->with('entity')->withCount('advertisements')->orderByDesc('id')->paginate(20)
        );
    }

    public function store(StoreAdvertiserRequest $request)
    {
        $this->authorize('create', Advertiser::class);

        $advertiser = new Advertiser($request->safe()->only(['name', 'contact', 'is_active']));
        $advertiser->entity_id = $this->entityId($request);
        $advertiser->save();

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'advertiser.created',
            subjectType: 'advertiser',
            subjectId: $advertiser->id,
            changes: ['name' => $advertiser->name],
        );

        return (new AdvertiserResource($advertiser->fresh()->load('entity')))->response()->setStatusCode(201);
    }

    public function show(Advertiser $advertiser)
    {
        $this->authorize('view', $advertiser);

        return new AdvertiserResource($advertiser->load('entity')->loadCount('advertisements'));
    }

    public function update(StoreAdvertiserRequest $request, Advertiser $advertiser)
    {
        $this->authorize('update', $advertiser);

        $advertiser->fill($request->safe()->only(['name', 'contact', 'is_active']));

        if ($request->has('entity')) {
            $advertiser->entity_id = $this->entityId($request);
        }

        $advertiser->save();

        // Hanya NAMA kolom yang berubah — `contact` data pribadi, nilainya
        // tidak ikut ke audit log.
        $fields = array_values(array_diff(array_keys($advertiser->getChanges()), ['updated_at']));

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'advertiser.updated',
            subjectType: 'advertiser',
            subjectId: $advertiser->id,
            changes: ['fields' => $fields],
        );

        return new AdvertiserResource($advertiser->fresh()->load('entity')->loadCount('advertisements'));
    }

    public function destroy(Request $request, Advertiser $advertiser)
    {
        $this->authorize('delete', $advertiser);

        // Pengiklan yang pernah punya iklan tidak dihapus (jejak
        // statistik dan audit); nonaktifkan lewat `is_active`.
        if ($advertiser->advertisements()->withTrashed()->exists()) {
            throw ValidationException::withMessages([
                'advertiser' => ['Pengiklan ini punya iklan. Nonaktifkan saja, jangan dihapus.'],
            ]);
        }

        $advertiser->delete();

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'advertiser.deleted',
            subjectType: 'advertiser',
            subjectId: $advertiser->id,
            changes: ['name' => $advertiser->name],
        );

        return response()->noContent();
    }

    private function entityId(Request $request): ?int
    {
        $ulid = $request->input('entity');

        return $ulid ? Entity::where('ulid', $ulid)->value('id') : null;
    }
}
