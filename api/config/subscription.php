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

    /*
     * Jendela notifikasi "akan berakhir", dalam jumlah hari SEBELUM
     * `ends_at`. Config, bukan konstanta kode — admin bisa mengubahnya
     * tanpa deploy (docs/phase2-progress.md Tahap 6). Nilai awal `[7, 1]`
     * bukan keputusan user yang mengikat (beda dari `grace_days`),
     * hanya titik awal yang wajar: H-7 dan H-1.
     *
     * `NotifyExpiringSubscriptions` mengirim SubscriptionExpiringNotification
     * tepat pada hari-hari ini sebelum `ends_at` — bukan jendela
     * rentang, satu hari persis, supaya idempoten dicek lewat
     * `whereDate('ends_at', now()->addDays($n))`, bukan `<=`.
     */
    'notify_days_before' => array_map(
        'intval',
        array_filter(explode(',', (string) env('SUBSCRIPTION_NOTIFY_DAYS_BEFORE', '7,1')), fn ($v) => $v !== '')
    ),

];
