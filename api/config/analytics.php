<?php

/*
 * Analitik Phase 4 Tahap 6 (docs/phase4-progress.md §0.0c, §0.6).
 * Nilai di sini HIDUP DI SATU TEMPAT: retensi dan jendela partisi dibaca
 * `ProfileEventPartitions`, hari agregat dibaca `DailyAnalyticsAggregator`.
 * Jangan tulis angka 90 atau 2 di tempat lain.
 */
return [

    /*
     * Masa simpan `profile_events` dalam hari. Partisi di-drop HANYA kalau
     * SELURUH rentangnya lebih tua dari ini — jadi umur kejadian
     * sebenarnya paling lama retention_days + ~31 hari (partisi bulanan).
     * `daily_analytics` tidak punya retensi (agregat, nol data pribadi).
     */
    'retention_days' => (int) env('ANALYTICS_RETENTION_DAYS', 90),

    /*
     * Berapa bulan ke depan (di luar bulan berjalan) partisi dibuat oleh
     * `analytics:ensure-partitions`. Dua bulan: scheduler yang mati
     * sebulan penuh belum membuat INSERT pertama bulan baru gagal.
     */
    'partitions_ahead' => (int) env('ANALYTICS_PARTITIONS_AHEAD', 2),

    /*
     * Zona waktu yang menentukan batas "hari" di `daily_analytics`.
     * Kosong = mengikuti `app.display_timezone` (dibaca `DailyAnalyticsAggregator`).
     */
    'timezone' => env('ANALYTICS_TIMEZONE'),

    /*
     * Umur garam harian `visitor_hash` di cache (jam). Lebih lama dari
     * satu hari supaya batas hari antarzona tidak memotong garam di
     * tengah hari; sesudah itu garam hilang dan hash lama tidak bisa
     * dihitung ulang dari IP.
     */
    'salt_ttl_hours' => (int) env('ANALYTICS_SALT_TTL_HOURS', 36),
];
