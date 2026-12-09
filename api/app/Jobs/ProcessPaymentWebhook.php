<?php

namespace App\Jobs;

use App\Models\PaymentWebhook;
use App\Services\PaymentNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Pemrosesan notifikasi pembayaran, DI LUAR request webhook
 * (docs/phase2-progress.md Tahap 4 langkah 7–8). Midtrans menunggu
 * balasan cepat; aktivasi langganan, audit log, dan penulisan tiga tabel
 * bukan pekerjaan yang pantas membuat notifikasi timeout lalu dikirim
 * ulang.
 *
 * Yang dikirim ke constructor adalah **ID baris `payment_webhooks`**,
 * bukan payload-nya. Payload besar di body job berarti data pembayaran
 * mentah hidup di dua tempat (tabel + queue), dan yang di queue tidak
 * bisa diaudit. Job membaca barisnya sendiri saat berjalan.
 */
class ProcessPaymentWebhook implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $webhookId,
    ) {}

    public function handle(PaymentNotificationService $service): void
    {
        $webhook = PaymentWebhook::find($this->webhookId);

        if ($webhook === null) {
            Log::warning('Baris payment_webhooks tidak ditemukan saat job berjalan.', [
                'webhook_id' => $this->webhookId,
            ]);

            return;
        }

        if ($webhook->processed_at !== null) {
            // Job di-retry queue sesudah barisnya selesai diproses.
            // Lapis pertama pertahanan retry; lapis kedua ada di
            // `PaymentNotificationService` (invoice yang sudah final
            // tidak ditulis ulang), karena baris ini bisa ber-
            // `processed_at` NULL justru ketika transaction sebelumnya
            // gagal di tengah.
            return;
        }

        $service->handle((array) $webhook->payload, $webhook->id);
    }
}
