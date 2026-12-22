<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Services\CheckoutQuoteService;
use Illuminate\Http\JsonResponse;

/**
 * `GET /api/entities/{ulid}/checkout-quotes`: berapa yang harus dibayar
 * entitas ini untuk setiap paket aktif berbayar x periode, termasuk kredit
 * upgrade prorata. Web membaca angka dan flag jadi dari sini (`is_upgrade`,
 * `available`, `amount_due`), bukan menghitung sendiri (CLAUDE.md "klien
 * tidak menyusun ulang aturan server"). Rumusnya sama persis dengan yang
 * menagih, `CheckoutQuoteService`.
 *
 * Gate sama dengan `/checkout`: `SubscriptionPolicy::subscribe()`. Hanya
 * baca, tidak di-throttle (pola `/subscription`).
 */
class CheckoutQuoteController extends Controller
{
    public function index(string $ulid, CheckoutQuoteService $quotes): JsonResponse
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('subscribe', $entity);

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
            'amount_due' => $quote['amount_due'],
            'is_upgrade' => $quote['is_upgrade'],
            'available' => $quote['available'],
        ], $quotes->quotesFor($entity));

        return response()->json(['data' => $data]);
    }
}
