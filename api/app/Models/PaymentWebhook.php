<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * ERD §5 `payment_webhooks`. Model TIPIS dengan sengaja: tidak ada
 * relasi `payment()`, karena baris ini bisa menyebut `order_id` yang
 * TIDAK punya pembayaran sama sekali (penyerang mengirim order_id
 * karangan, atau tanda tangannya tidak valid). Relasi yang selalu
 * `null` di separuh baris adalah relasi yang menyesatkan pembacanya.
 *
 * `$timestamps = false` — append-only, hanya `created_at` (diisi
 * database lewat `useCurrent()`), dan `processed_at` yang ditulis sekali
 * oleh `PaymentNotificationService`.
 */
class PaymentWebhook extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'gateway',
        'order_id',
        'transaction_status',
        'signature_key',
        'payload',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
