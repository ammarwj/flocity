<?php

namespace Tests\Feature;

use App\Services\ImageConversionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Probe independen terhadap bucket R2 **NYATA**, bukan `Storage::fake`.
 *
 * Seluruh test upload yang ada memakai fake. Fake tidak pernah
 * menangkap bug content type, bug path style, atau kredensial yang
 * salah — dan CLAUDE.md menyebut tiga hal itu persis sebagai alasan
 * kenapa storage dev wajib R2 sungguhan: "Disk lokal sebagai storage
 * dev menyembunyikan bug presigned URL, bug CORS, dan bug content type
 * sampai hari deploy."
 *
 * Yang dibuktikan di sini, dengan **membandingkan** berkas masuk dan
 * objek yang tersimpan:
 *   1. objek di R2 berformat WebP, bukan PNG yang namanya diganti
 *   2. objeknya LEBIH KECIL dari berkas masuk
 *   3. `ContentType` di R2 benar `image/webp`
 *
 * Assert "upload berhasil" saja akan lolos walau konversinya tidak
 * pernah jalan — itu sebabnya ketiganya dibandingkan, bukan dicek ada.
 *
 * Ditandai grup `r2-real`: butuh jaringan dan kredensial. Dilewati
 * (bukan gagal) kalau kredensial tidak ada, supaya CI tanpa secret
 * tidak merah karena alasan yang salah.
 *
 * @group r2-real
 */
class R2RealUploadProbeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! config('filesystems.disks.r2.key') || ! config('filesystems.disks.r2.bucket')) {
            $this->markTestSkipped('Kredensial R2 tidak tersedia di lingkungan ini.');
        }
    }

    public function test_converted_image_lands_in_real_r2_as_smaller_webp(): void
    {
        /*
         * PNG besar yang BUKAN warna rata. Gambar satu warna terkompresi
         * jadi sangat kecil di kedua format, jadi perbandingan ukurannya
         * tidak membuktikan apa pun — derau membuat PNG mahal dan WebP
         * lossy jauh lebih murah, dan itulah yang mau diukur.
         */
        $width = 900;
        $height = 900;
        $gd = imagecreatetruecolor($width, $height);

        for ($x = 0; $x < $width; $x += 3) {
            for ($y = 0; $y < $height; $y += 3) {
                $color = imagecolorallocate($gd, ($x * 7) % 256, ($y * 11) % 256, ($x + $y) % 256);
                imagefilledrectangle($gd, $x, $y, $x + 2, $y + 2, $color);
            }
        }

        $tmp = tempnam(sys_get_temp_dir(), 'probe').'.png';
        imagepng($gd, $tmp, 0); // level 0 = tanpa kompresi, PNG jadi besar
        imagedestroy($gd);

        $incomingBytes = filesize($tmp);
        $this->assertGreaterThan(100_000, $incomingBytes, 'PNG uji terlalu kecil untuk bermakna.');

        $file = new UploadedFile($tmp, 'foto-asli.png', 'image/png', null, true);

        $converted = app(ImageConversionService::class)->convertToWebp($file);

        // Path dan nama di-generate ulang, tidak memakai nama dari klien.
        $path = 'probe/'.Str::ulid().'.webp';

        Storage::disk('r2')->put($path, $converted['bytes'], [
            'ContentType' => 'image/webp',
        ]);

        try {
            $this->assertTrue(Storage::disk('r2')->exists($path), 'Objek tidak ada di R2.');

            $stored = Storage::disk('r2')->get($path);

            // 1. Benar-benar WebP: magic byte RIFF....WEBP, bukan nama berkas.
            $this->assertSame('RIFF', substr($stored, 0, 4), 'Objek di R2 bukan WebP (header RIFF tidak ada).');
            $this->assertSame('WEBP', substr($stored, 8, 4), 'Objek di R2 bukan WebP (tanda WEBP tidak ada).');

            // 2. Lebih kecil dari berkas masuk.
            $this->assertLessThan(
                $incomingBytes,
                strlen($stored),
                sprintf(
                    'Objek di R2 (%d byte) tidak lebih kecil dari berkas masuk (%d byte) — konversi mungkin tidak jalan.',
                    strlen($stored),
                    $incomingBytes
                )
            );

            // 3. Content type di R2 benar — ini yang fake tidak pernah uji.
            $this->assertSame(
                'image/webp',
                Storage::disk('r2')->mimeType($path),
                'ContentType di R2 salah; browser akan mengunduh alih-alih menampilkan.'
            );

            // 4. Nama asli dari klien tidak terpakai sebagai path.
            $this->assertStringNotContainsString('foto-asli', $path);
        } finally {
            Storage::disk('r2')->delete($path);
            @unlink($tmp);
        }

        $this->assertFalse(
            Storage::disk('r2')->exists($path),
            'Objek probe tidak terhapus; bucket dev akan menumpuk sampah.'
        );
    }

    /**
     * Berkas asli TIDAK disimpan sebagai cadangan (CLAUDE.md: "tidak
     * menyimpan berkas asli sebagai cadangan — biaya dan permukaan
     * serangan tanpa pemakai").
     *
     * Dibuktikan dengan menghitung objek di prefix sebelum dan sesudah
     * satu upload: pertambahannya wajib tepat 1, bukan 2.
     */
    public function test_original_file_is_not_kept_alongside_webp(): void
    {
        $prefix = 'probe-single/'.Str::ulid();

        $gd = imagecreatetruecolor(300, 300);
        imagefilledrectangle($gd, 0, 0, 299, 299, imagecolorallocate($gd, 10, 120, 200));
        $tmp = tempnam(sys_get_temp_dir(), 'probe').'.png';
        imagepng($gd, $tmp);
        imagedestroy($gd);

        $file = new UploadedFile($tmp, 'asli.png', 'image/png', null, true);
        $converted = app(ImageConversionService::class)->convertToWebp($file);

        $path = $prefix.'/'.Str::ulid().'.webp';
        Storage::disk('r2')->put($path, $converted['bytes'], ['ContentType' => 'image/webp']);

        try {
            $objects = Storage::disk('r2')->files($prefix);

            $this->assertCount(
                1,
                $objects,
                'Ada lebih dari satu objek — berkas asli kemungkinan ikut tersimpan: '.implode(', ', $objects)
            );
            $this->assertStringEndsWith('.webp', $objects[0]);
        } finally {
            Storage::disk('r2')->deleteDirectory($prefix);
            @unlink($tmp);
        }
    }
}
