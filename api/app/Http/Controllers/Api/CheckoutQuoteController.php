<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Services\CheckoutQuoteService;
use App\Services\DiscountCodeResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `GET /api/entities/{ulid}/checkout-quotes`: berapa yang harus dibayar
 * entitas ini untuk setiap paket aktif berbayar x periode, termasuk kredit
 * upgrade prorata. Web membaca angka dan flag jadi dari sini (`is_upgrade`,
 * `available`, `amount_due`), bukan menghitung sendiri (CLAUDE.md "klien
 * tidak menyusun ulang aturan server"). Rumusnya sama persis dengan yang
 * menagih, `CheckoutQuoteService`.
 *
 * Gate sama dengan `/checkout`: `SubscriptionPolicy::subscribe()`.
 *
 * `?code=` (kode diskon, 2026-12-23): kode yang tidak berlaku untuk
 * entitas ini (tidak ada, berakhir, kuota habis, sudah dipakai) membalas
 * 422 pada `discount_code`; kode yang berlaku tapi tidak cocok dengan
 * paket/periode tertentu muncul sebagai `discount_error` per baris.
 * Di-throttle `checkout-quotes` karena parameter itu bisa dipakai menebak
 * kode.
 */
class CheckoutQuoteController extends Controller
{
    public function index(Request $request, string $ulid, CheckoutQuoteService $quotes, DiscountCodeResolver $discounts): JsonResponse
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('subscribe', $entity);

        $request->validate(['code' => ['nullable', 'string', 'max:64']], [
            'code.string' => 'Kode diskon tidak ditemukan atau sudah tidak berlaku.',
            'code.max' => 'Kode diskon tidak ditemukan atau sudah tidak berlaku.',
        ]);
        $rawCode = trim((string) $request->query('code', ''));
        $discount = $rawCode !== '' ? $discounts->resolve($rawCode, $entity) : null;

        $data = array_map(fn (array $quote) => [
            'plan' => [
                'id' => $quote['plan']->ulid,
                'slug' => $quote['plan']->slug,
                'name' => $quote['plan']->name,
            ],
            'billing_period' => $quote['billing_period'],
            'list_price' => $quote['list_price'],
            'credit_amount' => $quote['credit_amount'],
            'credit_description' => $quote['credit_description'],
            'discount_amount' => $quote['discount_amount'],
            'discount_error' => $quote['discount_error'],
            'amount_due' => $quote['amount_due'],
            'is_upgrade' => $quote['is_upgrade'],
            'available' => $quote['available'],
            'requires_payment' => $quote['requires_payment'],
        ], $quotes->quotesFor($entity, $discount));

        return response()->json([
            'data' => $data,
            'discount' => $discount === null ? null : [
                'code' => $discount->code,
                'type' => $discount->type,
                'value' => $discount->value,
                // `description` sengaja tidak ada: catatan internal admin.
            ],
        ]);
    }
}
