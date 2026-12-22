<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk pembayaran di daftar transaksi admin (PRD §8.6,
 * docs/phase2-progress.md Tahap 7). Beda dari `PaymentResource` biasa
 * hanya menambah `gateway_order_id`/`gateway_transaction_id` — identifier
 * yang berguna bagi staf platform mencocokkan dengan dashboard Midtrans
 * saat menyelidiki transaksi, tapi tidak perlu dilihat pengelola entitas
 * biasa.
 *
 * SAMA seperti `PaymentResource`: `raw_response` dan seluruh
 * `payment_webhooks` TIDAK PERNAH ikut (docs/api-contract.md §5).
 * `invoice` disertakan hanya kalau relasinya dimuat, lewat
 * `InvoiceResource` yang sudah merender dari kolom `_snapshot`.
 *
 * @mixin Payment
 */
class PaymentAdminResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'gateway' => $this->gateway,
            'gateway_order_id' => $this->gateway_order_id,
            'gateway_transaction_id' => $this->gateway_transaction_id,
            'payment_type' => $this->payment_type,
            'amount' => $this->amount,
            'status' => $this->status,
            'fraud_status' => $this->fraud_status,
            'paid_at' => $this->paid_at,
            'created_at' => $this->created_at,
            'invoice' => $this->whenLoaded('invoice', fn () => new InvoiceResource($this->invoice)),
            'entity' => $this->whenLoaded(
                'invoice',
                fn () => $this->invoice?->relationLoaded('entity') ? self::entitySummary($this->invoice) : null,
            ),
        ];
    }

    /**
     * Entitas pemilik tagihan, cukup untuk mengenali dan membukanya di
     * admin: `ulid` (bukan PK) + nama + slug. Tidak ada kontak pemilik.
     *
     * @return array{id: string, name: string, slug: string}|null
     */
    public static function entitySummary(?Invoice $invoice): ?array
    {
        $entity = $invoice?->entity;

        return $entity ? [
            'id' => $entity->ulid,
            'name' => $entity->name,
            'slug' => $entity->slug,
        ] : null;
    }
}
