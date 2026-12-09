<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk satu percobaan bayar (docs/phase2-progress.md Tahap 7). Yang
 * SENGAJA tidak ada di sini: `raw_response` (payload gateway mentah —
 * data VA, nomor telepon, identitas pembayar; docs/api-contract.md §5),
 * `id`/`invoice_id` auto-increment, dan apa pun dari `payment_webhooks`.
 *
 * Dipakai di bawah invoice (satu invoice bisa punya beberapa percobaan
 * bayar kalau Snap token kedaluwarsa dan user membuka ulang) — TIDAK
 * dipakai sendirian lewat endpoint publik manapun.
 *
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'gateway' => $this->gateway,
            'payment_type' => $this->payment_type,
            'amount' => $this->amount,
            'status' => $this->status,
            'fraud_status' => $this->fraud_status,
            'paid_at' => $this->paid_at,
            'created_at' => $this->created_at,
        ];
    }
}
