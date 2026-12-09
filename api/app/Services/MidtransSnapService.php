<?php

namespace App\Services;

use App\Models\Invoice;
use Midtrans\Config as MidtransConfig;
use Midtrans\Snap;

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
        $params = [
            'transaction_details' => [
                'order_id' => $invoice->number,
                'gross_amount' => $invoice->amount,
            ],
            'custom_expiry' => [
                'expiry_duration' => (int) config('midtrans.payment_expiry_duration', 24),
                'unit' => (string) config('midtrans.payment_expiry_unit', 'hour'),
            ],
        ];

        $enabledPayments = (array) config('midtrans.enabled_payments', []);

        if ($enabledPayments !== []) {
            $params['enabled_payments'] = $enabledPayments;
        }

        $response = Snap::createTransaction($params);

        return [
            'snap_token' => (string) $response->token,
            'redirect_url' => (string) $response->redirect_url,
        ];
    }
}
