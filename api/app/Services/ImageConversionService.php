<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Exceptions\ImageException;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use InvalidArgumentException;
use RuntimeException;

/**
 * PENJAWAB TUNGGAL untuk "ubah gambar masuk jadi WebP terkompresi di
 * server" (CLAUDE.md invarian "gambar masuk sebagai WebP terkompresi").
 *
 * Dipanggil dari EntityMediaController, bukan dihitung ulang di tempat
 * lain. Alasan ganda konversi ulang: optimasi (PRD §11.1) DAN keamanan
 * (PRD §11.2) — decode+re-encode membuang payload apa pun yang
 * menumpang di dalam byte gambar asli, jadi berkas asli TIDAK PERNAH
 * disimpan, di R2 maupun di disk lokal.
 *
 * Driver GD dipilih eksplisit (bukan auto-detect) karena itu yang
 * terverifikasi WebP `true` di container Docker API (lihat
 * Dockerfile); Imagick tidak terpasang di lingkungan ini.
 */
class ImageConversionService
{
    private const WEBP_QUALITY = 80;

    private ImageManager $manager;

    public function __construct()
    {
        $this->manager = ImageManager::usingDriver(GdDriver::class);
    }

    /**
     * Konversi dengan batas ukuran milik tempat pakainya
     * (`config/media.php`). Slot tak dikenal melempar: tanpa itu, slot
     * baru yang lupa didaftarkan menyimpan foto 4000px tanpa ada yang tahu.
     *
     * @return array{bytes: string, width: int, height: int}
     */
    public function convertForSlot(UploadedFile $file, string $slot): array
    {
        $edge = config('media.max_edge.'.$slot);

        if (! is_int($edge) || $edge < 1) {
            throw new InvalidArgumentException("Batas ukuran gambar untuk slot [{$slot}] belum diatur di config/media.php.");
        }

        return $this->convertToWebp($file, $edge, $edge);
    }

    /**
     * Decode isi berkas (dari BYTE, bukan dari ekstensi nama/klaim
     * mime klien) dan encode ulang sebagai WebP. Melempar
     * ImageConversionException kalau isinya bukan gambar raster yang
     * bisa didekode GD — ini sekaligus validasi mime berbasis konten,
     * sejalan dengan "validasi tipe nyata (mime/magic byte)".
     *
     * `$maxWidth`/`$maxHeight` opsional: gambar diperkecil supaya muat di
     * kotak itu dengan rasio tetap, tidak pernah diperbesar. Tanpa
     * keduanya perilakunya persis seperti sebelumnya (ukuran asli).
     *
     * @return array{bytes: string, width: int, height: int}
     */
    public function convertToWebp(UploadedFile $file, ?int $maxWidth = null, ?int $maxHeight = null): array
    {
        $raw = file_get_contents($file->getRealPath());

        if ($raw === false || $raw === '') {
            throw new RuntimeException('Berkas tidak bisa dibaca.');
        }

        try {
            $image = $this->manager->decodeBinary($raw);
        } catch (ImageException $e) {
            // Mencakup DecoderException (byte tidak bisa didekode) dan
            // NotSupportedException (mime terdeteksi tapi tidak
            // didukung, misal SVG) — keduanya berarti "bukan gambar
            // raster yang valid", bukan error sistem.
            throw new ImageConversionException(
                'Berkas bukan gambar yang valid.',
                previous: $e
            );
        }

        if ($maxWidth !== null || $maxHeight !== null) {
            $image = $image->scaleDown($maxWidth, $maxHeight);
        }

        $encoded = $image->encodeUsingFormat(Format::WEBP, quality: self::WEBP_QUALITY);

        return [
            'bytes' => (string) $encoded,
            'width' => $image->width(),
            'height' => $image->height(),
        ];
    }
}
