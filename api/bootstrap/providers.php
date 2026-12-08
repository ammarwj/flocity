<?php

use App\Providers\AppServiceProvider;
use SimpleSoftwareIO\QrCode\QrCodeServiceProvider;

return [
    AppServiceProvider::class,
    // simplesoftwareio/simple-qrcode tidak mendeklarasikan package
    // discovery (extra.laravel kosong di composer.json paketnya),
    // jadi provider-nya wajib didaftarkan manual di sini — satu-
    // satunya tempat registrasi provider di proyek ini (CLAUDE.md
    // "Jangan bangun dari nol": pakai provider resmi paket, bukan
    // menulis binding sendiri).
    QrCodeServiceProvider::class,
];
