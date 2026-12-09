<?php

return [

    /*
     * Kredensial Midtrans. `server_key` HANYA dibaca
     * `App\Services\MidtransSnapService` (penerbitan Snap token) dan
     * `App\Services\MidtransSignatureVerifier` (verifikasi tanda tangan
     * webhook) — tidak ada tempat ketiga, dan tidak pernah dikirim ke
     * klien.
     *
     * `client_key` BOLEH sampai ke browser (itu memang fungsinya: Snap.js
     * memakainya). Membalik keduanya adalah kebocoran kunci server, jadi
     * perbedaannya ditulis di sini, bukan diingat
     * (docs/phase2-progress.md Tahap 4).
     */
    'server_key' => env('MIDTRANS_SERVER_KEY'),
    'client_key' => env('MIDTRANS_CLIENT_KEY'),
    'merchant_id' => env('MIDTRANS_MERCHANT_ID'),

    'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
    'is_sanitized' => (bool) env('MIDTRANS_IS_SANITIZED', true),
    'is_3ds' => (bool) env('MIDTRANS_IS_3DS', true),

    /*
     * Keputusan user 2026-12-09: hanya VA bank + QRIS. Dibaca jadi array
     * untuk parameter Snap `enabled_payments`. Bank spesifik mana yang
     * hidup tetap diputuskan user di dashboard Midtrans — daftar di sini
     * hanya channel yang boleh ditawarkan.
     */
    'enabled_payments' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('MIDTRANS_ENABLED_PAYMENTS', ''))
    ))),

    /*
     * Dipasangkan jadi parameter Snap `custom_expiry`, dan dipakai
     * `InvoiceService` untuk menghitung `invoices.due_at` — SATU nilai,
     * dua pembaca, supaya jendela bayar yang dilihat user di invoice
     * sama dengan jendela yang Midtrans tegakkan. Dua angka berbeda di
     * dua tempat berarti invoice yang kedaluwarsa lebih cepat atau lebih
     * lambat dari yang tertulis di tagihannya.
     *
     * `unit` salah satu dari "minute"/"hour"/"day" (istilah Midtrans).
     */
    'payment_expiry_duration' => (int) env('MIDTRANS_PAYMENT_EXPIRY_DURATION', 24),
    'payment_expiry_unit' => env('MIDTRANS_PAYMENT_EXPIRY_UNIT', 'hour'),

];
