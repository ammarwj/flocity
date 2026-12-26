<?php

namespace App\Http\Resources;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk invoice di API (docs/api-contract.md §6). Dirender SELURUHNYA
 * dari kolom invoice itu sendiri — `plan_name_snapshot`,
 * `billing_period_snapshot`, `amount` — dan TIDAK PERNAH dari relasi
 * `plan()`. Invoice yang dirender lewat join ke `plans` ikut berubah
 * saat admin menaikkan harga, tanpa ada test yang merah (PRD §2.2
 * aturan 10).
 *
 * Yang SENGAJA tidak ada di sini: `id` auto-increment, `plan_id`,
 * `entity_id`, `user_id` (ketiganya PK internal — kontrak §3), dan
 * apa pun dari `payments` (`raw_response` berisi payload gateway mentah;
 * kontrak §5).
 *
 * @mixin Invoice
 */
class InvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'number' => $this->number,
            'plan_name' => $this->plan_name_snapshot,
            'billing_period' => $this->billing_period_snapshot,
            'amount' => $this->amount,
            // Rincian upgrade prorata (2026-12-23). `list_price` NULL pada
            // invoice lama = tanpa rincian; `amount` tetap yang dibayar.
            'list_price' => $this->list_price_snapshot,
            'credit_amount' => (int) $this->credit_amount,
            'credit_description' => $this->credit_description_snapshot,
            // Kode diskon (2026-12-23): snapshot kode dan potongannya.
            'discount_code' => $this->discount_code_snapshot,
            'discount_amount' => (int) $this->discount_amount,
            'status' => $this->status,
            'period_start' => $this->period_start,
            'period_end' => $this->period_end,
            'issued_at' => $this->issued_at,
            'due_at' => $this->due_at,
            'paid_at' => $this->paid_at,
            // Hanya di detail: `null` = metode belum dipilih.
            'payment_method' => $this->whenLoaded(
                'payments',
                fn () => Payment::typeLabel($this->payments->sortByDesc('id')->first()?->payment_type),
            ),
        ];
    }
}
