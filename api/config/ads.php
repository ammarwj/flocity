<?php

/*
 * Iklan Phase 4 Tahap 7 (docs/phase4-progress.md §0.7). Nilai di sini
 * HIDUP DI SATU TEMPAT; jangan tulis ulang di resolver atau resource.
 */
return [

    /*
     * Berapa iklan yang dikembalikan `GET /api/ads` per placement.
     * Satu per halaman: slot iklan tidak boleh mencuri perhatian dari
     * isi halaman (design system: satu aksen per halaman).
     */
    'slots_per_placement' => (int) env('ADS_SLOTS_PER_PLACEMENT', 1),

    /*
     * Berapa jam sesudah `ends_at` klik pada iklan `active` masih
     * DIALIHKAN (tanpa dihitung). Halaman publik di-cache ISR, jadi
     * slot lama masih terlihat sebentar sesudah masa tayang habis.
     * Bukan perpanjangan tayang: `scopeLive()` tidak membaca nilai ini.
     */
    'click_redirect_grace_hours' => (int) env('ADS_CLICK_REDIRECT_GRACE_HOURS', 24),

    /*
     * Host yang TIDAK boleh jadi `target_url` iklan: domain Flo City
     * sendiri. Iklan yang mengarah ke domain kita bukan iklan eksternal,
     * dan `flocity.id` di tujuan redirect memberi penyerang halaman
     * phishing bernama kita. Cocok untuk host persis ATAU subdomainnya.
     * Daftar tambahan lewat env, dipisah koma. Host web diturunkan dari
     * `app.frontend_url` dan host API dari `app.url`, jadi tidak ada
     * nama domain yang ditulis keras di kode.
     */
    'blocked_target_hosts' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ADS_BLOCKED_TARGET_HOSTS', 'flocity.id'))
    ))),
];
