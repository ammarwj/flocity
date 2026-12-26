<?php

/*
 * Kiriman formulir: ekspor (keputusan user 2026-12-17, dibaca
 * `FormSubmissionExportService` dan `FormExportRequest`) dan email
 * pemberitahuan (`FormSubmissionNotifier`). Nilai di sini HIDUP DI SATU
 * TEMPAT; jangan tulis angkanya di tempat lain.
 */
return [

    /*
     * Batas baris per satu ekspor. Melebihi ini DITOLAK (422, pengelola
     * diminta mempersempit rentang tanggal), TIDAK dipotong diam-diam:
     * berkas yang kelihatan lengkap padahal terpotong lebih buruk dari
     * tidak ada berkas.
     */
    'export_max_rows' => (int) env('FORMS_EXPORT_MAX_ROWS', 5000),

    /* Rentang tanggal terlebar yang boleh diminta, dalam hari. */
    'export_max_range_days' => (int) env('FORMS_EXPORT_MAX_RANGE_DAYS', 366),

    /*
     * Jendela email "ada pesan baru", dalam menit. Kiriman pertama langsung
     * dikabarkan; kiriman lain di jendela yang sama digabung jadi satu email.
     */
    'notify_window_minutes' => (int) env('FORMS_NOTIFY_WINDOW_MINUTES', 30),
];
