<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Subscription\StoreDowngradeRequest;
use App\Http\Resources\SubscriptionHistoryResource;
use App\Http\Resources\SubscriptionResource;
use App\Models\Entity;
use App\Models\Plan;
use App\Models\SubscriptionHistory;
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
 * `history()` (Tahap 7) memakai gate yang SAMA dengan `show()` —
 * ditaruh di controller ini, bukan controller baru, karena isolasi dan
 * gate-nya identik dengan `GET /subscription`, dan membuat controller
 * terpisah untuk satu method yang membagi seluruh docblock/gate ini
 * hanya menambah tempat untuk lupa menjaga keduanya sinkron.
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

    /**
     * `GET /subscription/history` — riwayat perubahan paket entitas,
     * terbaru dulu, deterministik (`created_at` lalu `id` sebagai
     * tie-breaker — dua baris bisa punya `created_at` identik kalau
     * ditulis dalam transaction yang sama). READ-ONLY sepenuhnya:
     * controller ini tidak punya jalur tulis ke `subscription_history`
     * sama sekali (penulisnya tetap `SubscriptionChangeService` Tahap 5
     * dan scheduler Tahap 6, append-only, PRD §2.2 aturan 11).
     */
    public function history(string $ulid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('subscribe', $entity);

        $history = SubscriptionHistory::where('entity_id', $entity->id)
            ->with(['fromPlan', 'toPlan', 'changedBy'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);

        return SubscriptionHistoryResource::collection($history)->response();
    }
}
