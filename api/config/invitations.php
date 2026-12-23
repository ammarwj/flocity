<?php

/*
 * Undangan pengelola entitas lewat email (keputusan user 2026-12-23).
 */
return [
    /*
     * Kata sandi awal untuk akun yang DIBUAT dari undangan. Nilainya hanya
     * di `.env`, tidak pernah di repo (CLAUDE.md "tidak ada secret di
     * repository"). Kosong = akun dibuat dengan kata sandi acak yang tidak
     * diketahui siapa pun, dan satu-satunya jalan masuk adalah tautan di
     * email. Gagal aman, bukan gagal terbuka.
     *
     * Akun yang masih memakai nilai ini dikunci ke "buat kata sandi baru"
     * (`must_change_password`, `EnsurePasswordChanged`).
     */
    'default_password' => env('INVITE_DEFAULT_PASSWORD'),

    /* Masa berlaku tautan undangan di email, dalam hari. */
    'ttl_days' => (int) env('INVITE_TTL_DAYS', 7),
];
