<?php

namespace App\Services;

use App\Models\Invoice;
use App\Support\MidtransFinishUrl;
use Midtrans\Config as MidtransConfig;
use Midtrans\Snap;
use Midtrans\Transaction;
use Throwable;

/**
 * SATU-SATUNYA tempat `MIDTRANS_SERVER_KEY` dibaca untuk memanggil
 * Midtrans, dan satu-satunya pembungkus `\Midtrans\Snap`
 * (docs/phase2-progress.md Tahap 4). SDK resmi dipakai di sini karena di
 * sini ia memang menyelesaikan masalah (CLAUDE.md "Jangan bangun dari
 * nol") — berbeda dari verifikasi tanda tangan webhook, yang SDK-nya
 * justru tidak lakukan (§0.6).
 *
 * `Config` Midtrans adalah static property global, jadi ia di-set di
 * constructor, sekali per instance, bukan di tiap pemanggilan — dan
 * bukan di `AppServiceProvider`, karena di sana ia akan ter-set pada
 * SETIAP request termasuk yang tidak menyentuh pembayaran sama sekali.
 *
 * Class ini SENGAJA non-final dan method-nya instance (bukan static):
 * test memakai `$this->mock(MidtransSnapService::class, …)` supaya
 * `composer test` tidak pernah mengetuk Midtrans sungguhan. Method
 * static di sini akan membuat seluruh alur checkout tidak bisa diuji
 * tanpa kredensial, dan test yang butuh kredensial adalah test yang
 * di-skip di CI lalu lupa dijalankan.
 */
class MidtransSnapService
{
    public function __construct()
    {
        MidtransConfig::$serverKey = (string) config('midtrans.server_key');
        MidtransConfig::$clientKey = (string) config('midtrans.client_key');
        MidtransConfig::$isProduction = (bool) config('midtrans.is_production');
        MidtransConfig::$isSanitized = (bool) config('midtrans.is_sanitized');
        MidtransConfig::$is3ds = (bool) config('midtrans.is_3ds');
    }

    /**
     * Terbitkan Snap token untuk satu invoice.
     *
     * `order_id` = `invoices.number` dan `gross_amount` =
     * `invoices.amount` — keduanya dari invoice MILIK SISTEM, bukan dari
     * apa pun yang klien kirim di body checkout. `item_details`
     * SENGAJA tidak dikirim: `Snap::createTransaction()` menghitung
     * ulang `gross_amount` dari item kalau ia ada (baca vendor
     * `Snap.php`), dan itu akan membuat nominal yang dikirim ke Midtrans
     * berasal dari dua sumber.
     *
     * @return array{snap_token: string, redirect_url: string}
     */
    public function token(Invoice $invoice): array
    {
        $this->routeNotificationsHere();

        $response = Snap::createTransaction($this->params($invoice));

        return [
            'snap_token' => (string) $response->token,
            'redirect_url' => (string) $response->redirect_url,
        ];
    }

    /**
     * Status order ini menurut Midtrans, atau `null` kalau pembeli belum
     * memilih metode (Midtrans baru mencatat transaksi sesudah itu dan
     * membalas 404). Hanya untuk memutuskan langkah berikutnya; status
     * invoice tetap ditulis webhook.
     */
    public function status(Invoice $invoice): ?string
    {
        $this->routeNotificationsHere();

        try {
            return (string) Transaction::status($invoice->number)->transaction_status;
        } catch (Throwable $e) {
            if ($e->getCode() === 404) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * Batalkan order yang belum dibayar. Melempar kalau Midtrans menolak,
     * misalnya karena order itu baru saja dibayar.
     */
    public function cancel(Invoice $invoice): void
    {
        $this->routeNotificationsHere();

        Transaction::cancel($invoice->number);
    }

    /**
     * Body request Snap untuk satu invoice. Publik supaya bisa diuji tanpa
     * mengetuk Midtrans: `Snap::createTransaction()` static dan tidak bisa
     * di-mock, jadi isi yang dikirim diuji di sini.
     *
     * `callbacks.finish` WAJIB selalu ada; alasan dan sumber nilainya
     * (default kode atau setelan super admin) ada di `MidtransFinishUrl`.
     *
     * @return array<string, mixed>
     */
    public function params(Invoice $invoice): array
    {
        $params = [
            'transaction_details' => [
                'order_id' => $invoice->number,
                'gross_amount' => $invoice->amount,
            ],
            'custom_expiry' => $this->expiry($invoice),
            'callbacks' => [
                'finish' => $this->finishUrl($invoice),
            ],
        ];

        $enabledPayments = (array) config('midtrans.enabled_payments', []);

        if ($enabledPayments !== []) {
            $params['enabled_payments'] = $enabledPayments;
        }

        return $params;
    }

    /**
     * Token yang diterbitkan ulang memakai SISA waktu invoice, bukan jendela
     * penuh yang baru: `due_at` tidak bergeser, dan kuota kode diskon hanya
     * ditahan sampai saat itu.
     *
     * @return array{expiry_duration: int, unit: string}
     */
    private function expiry(Invoice $invoice): array
    {
        if ($invoice->issued_at?->lessThan(now()->subMinute()) && $invoice->due_at?->isFuture()) {
            return [
                'expiry_duration' => max(1, (int) floor(now()->diffInMinutes($invoice->due_at))),
                'unit' => 'minute',
            ];
        }

        return [
            'expiry_duration' => (int) config('midtrans.payment_expiry_duration', 24),
            'unit' => (string) config('midtrans.payment_expiry_unit', 'hour'),
        ];
    }

    public function finishUrl(Invoice $invoice): string
    {
        return MidtransFinishUrl::for($invoice);
    }

    /**
     * Pasang `X-Override-Notification` untuk request berikutnya, lihat
     * `config/midtrans.php` `notification_url` untuk alasannya.
     *
     * `$curlOptions` DIKOSONGKAN dulu, dan itu load-bearing: SDK
     * (`ApiRequestor`, v2.6) MENAMBAHKAN header override ke static
     * `Config::$curlOptions` di tiap request tanpa pernah membuangnya.
     * Di proses yang hidup lama (queue worker, test suite) header-nya
     * menumpuk satu per transaksi. Tidak ada yang lain di aplikasi ini
     * yang memakai `$curlOptions`, jadi mengosongkannya tidak membuang apa
     * pun.
     */
    private function routeNotificationsHere(): void
    {
        MidtransConfig::$curlOptions = [];
        MidtransConfig::$appendNotifUrl = null;
        MidtransConfig::$overrideNotifUrl = (string) config('midtrans.notification_url');
    }
}
