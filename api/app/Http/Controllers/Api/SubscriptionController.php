<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Subscription\StoreDowngradeRequest;
use App\Http\Resources\SubscriptionResource;
use App\Models\Entity;
use App\Models\Plan;
use App\Services\SubscriptionChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lihat & kelola langganan satu entitas (docs/phase2-progress.md
 * Tahap 5). Gate SATU-SATUNYA: `SubscriptionPolicy::subscribe()`
 * (`entity.subscription.manage`) — dipakai untuk LIHAT dan KELOLA
 * sekaligus, sama seperti `SubscriptionCheckoutController`, supaya satu
 * permission menjawab seluruh wewenang komersial entitas secara
 * konsisten. Kalau nanti "lihat saja" perlu dipisah dari "kelola", itu
 * permission baru, bukan dipisah diam-diam di sini.
 *
 * Entitas di-resolve manual dari `{ulid}`, pola yang sama dengan
 * `EntityMediaController::resolveEntity()`/`SubscriptionCheckoutController`
 * — grup rute ini memakai `{ulid}`, sementara `Entity::getRouteKeyName()`
 * menjawab `slug`.
 */
class SubscriptionController extends Controller
{
    private function resolveEntity(string $ulid): Entity
    {
        return Entity::where('ulid', $ulid)->firstOrFail();
    }

    public function show(string $ulid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('subscribe', $entity);

        return (new SubscriptionResource($entity))->response();
    }

    public function store(
        StoreDowngradeRequest $request,
        string $ulid,
        SubscriptionChangeService $changes,
    ): JsonResponse {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('subscribe', $entity);

        $plan = Plan::where('ulid', $request->validated('plan'))->firstOrFail();

        $changes->scheduleDowngrade($entity, $plan, $request->user());

        return (new SubscriptionResource($entity->refresh()))->response();
    }

    public function destroy(
        Request $request,
        string $ulid,
        SubscriptionChangeService $changes,
    ): JsonResponse {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('subscribe', $entity);

        $changes->cancelScheduledDowngrade($entity, $request->user());

        return (new SubscriptionResource($entity->refresh()))->response();
    }
}
