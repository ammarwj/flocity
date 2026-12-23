<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Subscription\StoreCheckoutRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Entity;
use App\Models\Payment;
use App\Models\Plan;
use App\Services\InvoiceService;
use App\Services\MidtransSnapService;
use App\Services\ZeroAmountSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Checkout langganan (PRD §7.2 langkah 1–5,
 * docs/phase2-progress.md Tahap 4).
 *
 * Yang controller ini lakukan: otorisasi, lalu mendelegasikan ke dua
 * service, lalu mencatat satu baris `payments` berstatus `pending`.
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
        InvoiceService $invoices,
        MidtransSnapService $snap,
        ZeroAmountSettlementService $settlement,
    ): JsonResponse {
        // Entitas di-resolve manual, sama alasan
        // `EntityMediaController::resolveEntity()`: grup rute ini pakai
        // `{ulid}`, sementara `Entity::getRouteKeyName()` menjawab
        // `slug`.
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('subscribe', $entity);

        $plan = Plan::where('ulid', $request->validated('plan'))->firstOrFail();

        /*
         * Terbit dan (kalau Rp0) lunas dalam SATU transaksi, jadi kunci baris
         * kode diskon yang diambil `InvoiceService` bertahan sampai invoice
         * Rp0 sudah `paid`. Ditemukan audit keamanan 2026-12-23 lewat 6
         * request serentak: dengan dua transaksi terpisah, request kedua
         * melihat invoice pertama masih `pending` (belum `paid`), lolos
         * "sekali per entitas", dan entitas yang sama diaktifkan dua kali.
         * Snap tetap DI LUAR transaksi: panggilan jaringan tidak boleh
         * menahan kunci.
         */
        $invoice = DB::transaction(function () use ($invoices, $settlement, $request, $entity, $plan) {
            $invoice = $invoices->issue(
                $request->user(),
                $entity,
                $plan,
                $request->validated('billing_period'),
                $request->validated('discount_code'),
            );

            return $invoice->amount === 0 ? $settlement->settle($invoice, $request->user()) : $invoice;
        });

        if ($invoice->status === 'paid') {
            return response()->json([
                'snap_token' => null,
                'redirect_url' => null,
                'settled' => true,
                'invoice' => new InvoiceResource($invoice),
            ], Response::HTTP_CREATED);
        }

        $snapResult = $snap->token($invoice);

        // Baris `payments` dibuat SESUDAH Snap berhasil: order yang
        // tidak pernah sampai ke Midtrans tidak perlu baris pembayaran,
        // dan `gateway_order_id` yang sudah terpakai akan memblokir
        // percobaan ulang invoice yang sama. Invoice-nya tetap ada
        // (pending, lalu kedaluwarsa) — itu jejak yang benar.
        Payment::create([
            'invoice_id' => $invoice->id,
            'gateway' => 'midtrans',
            'gateway_order_id' => $invoice->number,
            'amount' => $invoice->amount,
            'status' => 'pending',
        ]);

        return response()->json([
            'snap_token' => $snapResult['snap_token'],
            'redirect_url' => $snapResult['redirect_url'],
            'settled' => false,
            'invoice' => new InvoiceResource($invoice),
        ], Response::HTTP_CREATED);
    }
}
