<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Subscription\StoreCheckoutRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Entity;
use App\Models\Plan;
use App\Services\SubscriptionCheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Checkout langganan (PRD §7.2 langkah 1–5,
 * docs/phase2-progress.md Tahap 4).
 *
 * Yang controller ini lakukan: otorisasi, lalu mendelegasikan ke
 * `SubscriptionCheckoutService`.
 * Yang ia TIDAK lakukan — dan tidak boleh pernah lakukan: menulis
 * `paid`, menyentuh `subscriptions`, atau mempercayai nominal dari body
 * request. Langganan menjadi aktif HANYA lewat webhook terverifikasi
 * (CLAUDE.md "Pembayaran").
 *
 * Pengecualian tunggal (keputusan user 2026-12-23): invoice yang jadi
 * Rp0 karena kode diskon diselesaikan `ZeroAmountSettlementService`
 * tanpa Snap, dan balasannya `settled: true` dengan `snap_token` null.
 * Nominal 0 itu hasil hitungan server, tidak pernah dari body.
 *
 * Isolasi antarentitas lewat `SubscriptionPolicy::subscribe()` —
 * 403, bukan 404, karena ini konteks dashboard (api-contract.md §403 vs
 * 404), sama seperti `EntityMediaController`.
 */
class SubscriptionCheckoutController extends Controller
{
    public function store(
        StoreCheckoutRequest $request,
        string $ulid,
        SubscriptionCheckoutService $checkout,
    ): JsonResponse {
        // Entitas di-resolve manual, sama alasan
        // `EntityMediaController::resolveEntity()`: grup rute ini pakai
        // `{ulid}`, sementara `Entity::getRouteKeyName()` menjawab
        // `slug`.
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('subscribe', $entity);

        $plan = Plan::where('ulid', $request->validated('plan'))->firstOrFail();

        $result = $checkout->start(
            $request->user(),
            $entity,
            $plan,
            $request->validated('billing_period'),
            $request->validated('discount_code'),
        );

        return response()->json([
            'snap_token' => $result['snap_token'],
            'redirect_url' => $result['redirect_url'],
            'settled' => $result['snap_token'] === null,
            'invoice' => new InvoiceResource($result['invoice']),
        ], Response::HTTP_CREATED);
    }
}
