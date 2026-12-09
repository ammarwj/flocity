<?php

return [

    /*
     * Keputusan user 2026-12-09 poin 2 — grace period 3 hari sesudah
     * `ends_at` sebelum paket turun ke default. SATU-SATUNYA tempat
     * angka ini hidup (docs/phase2-progress.md §0, Tahap 2) — jangan
     * tulis `3` lagi di `FeatureResolver` atau di scheduler Tahap 6,
     * keduanya WAJIB membaca `config('subscription.grace_days')`.
     *
     * Bukan `config/midtrans.php`: ini aturan langganan Flo City
     * sendiri, bukan setelan gateway pembayaran.
     *
     * Default `3`, bukan `0` — env yang terlupa di production tidak
     * boleh diam-diam mencabut grace seluruh pelanggan.
     */
    'grace_days' => (int) env('SUBSCRIPTION_GRACE_DAYS', 3),

];
