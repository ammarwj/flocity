<?php

namespace App\Services;

use RuntimeException;

/**
 * Berkas yang diunggah isinya bukan gambar raster yang bisa didekode
 * server — baik karena bukan gambar sama sekali (teks, biner acak)
 * maupun karena format yang sengaja ditolak (SVG, lihat
 * `StoreEntityMediaRequest`). Controller menangkap ini dan menolak
 * dengan 422, bukan 500 — ini kesalahan INPUT pengguna, bukan bug
 * server.
 */
class ImageConversionException extends RuntimeException {}
