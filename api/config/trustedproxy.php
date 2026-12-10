<?php

return [

    /*
     * Dibaca `bootstrap/app.php` untuk `$middleware->trustProxies(at: ...)`.
     * SATU-SATUNYA tempat nilai ini hidup — jangan tulis IP/CIDR proxy
     * lagi di tempat lain.
     *
     * Bentuk nilai `TRUSTED_PROXIES` di env: daftar IP/CIDR dipisah
     * koma (mis. "10.0.0.0/8,192.168.1.1"), ATAU literal `*` untuk
     * mempercayai semua proxy (lihat peringatan di `bootstrap/app.php`
     * sebelum memakai `*` di production).
     *
     * Default (TANPA env sama sekali): STRING KOSONG → array KOSONG →
     * NOL proxy dipercaya. Diubah dari `*` ke kosong oleh audit
     * keamanan 2026-12-10 (Phase 3) — default `*` "aman" HANYA karena
     * asumsi topologi dev yang tidak pernah ditegaskan di kode:
     * container `api` cuma terjangkau lewat compose/host port
     * mapping. Begitu `TRUSTED_PROXIES` lupa diisi di `.env`
     * production (lupa isi env adalah kegagalan paling umum, bukan
     * kasus tepi), default `*` diam-diam mempercayai HEADER
     * `X-Forwarded-For` dari SIAPA PUN — bukan hanya nginx — dan
     * `$request->ip()` jadi bisa dipalsukan satu header oleh siapa
     * pun yang mencapai port API, MEMBALIK seluruh rate limit per-IP
     * (`throttle:auth-login`, `throttle:public-services-reports`, dkk)
     * jadi bisa dilewati. Gagal kosong (fail-loud: proxy tidak
     * dipercaya, rate limit tetap jalan dari `REMOTE_ADDR` asli) lebih
     * aman daripada gagal diam percaya semua (fail-silent).
     *
     * Dev TIDAK butuh `*` — isi `TRUSTED_PROXIES` eksplisit di
     * `api/.env` (bukan `.env.example`) kalau dev benar-benar butuh
     * mempercayai proxy tertentu. Production WAJIB isi IP/CIDR nginx
     * yang sebenarnya, BUKAN `*`.
     */
    'proxies' => (function (): string|array {
        $raw = trim((string) env('TRUSTED_PROXIES', ''));

        if ($raw === '*') {
            return '*';
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    })(),

];
