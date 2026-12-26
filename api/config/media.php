<?php

/*
 * Kotak maksimal (px) gambar yang disimpan, per tempat pakai. Gambar yang
 * lebih besar diperkecil saat upload dengan rasio tetap; yang lebih kecil
 * tidak pernah diperbesar. Dibaca `ImageConversionService::convertForSlot()`
 * saja. Mengubah angkanya hanya berlaku untuk unggahan berikutnya.
 *
 * Angkanya sekitar dua kali lebar tampil (layar retina), dibatasi 1920.
 */
return [
    'max_edge' => [
        'logo' => 512,
        'cover' => 1920,
        'gallery' => 1600,
        'catalog' => 1200,
        'article' => 1600,
        'promo' => 1920,
        'page' => 1600,
        // Kartu nama dicetak: 90 mm pada 600 dpi sekitar 2126 px.
        'business-card' => 2160,
        // Banner iklan dikirim ke browser apa adanya, tanpa next/image.
        'ad' => 1920,
    ],
];
