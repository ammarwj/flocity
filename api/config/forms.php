<?php

/*
 * Ekspor kiriman formulir (keputusan user 2026-12-17). Nilai di sini
 * HIDUP DI SATU TEMPAT — dibaca `FormSubmissionExportService` dan
 * `FormExportRequest`; jangan tulis angkanya di tempat lain.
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
];
