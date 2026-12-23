<?php

namespace App\Services;

use App\Models\MediaFile;
use App\Models\User;
use App\Support\PlatformSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

/**
 * Logo dan favicon situs Flocity, diganti super admin tanpa deploy.
 *
 * SATU-SATUNYA jalur yang menulis `platform_settings.site_logo` /
 * `site_favicon` dan yang menyentuh objeknya di R2, termasuk
 * menghapusnya. Jalurnya sama dengan banner iklan
 * (`ImageConversionService` -> WebP -> R2 -> `media_files`): berkas asli
 * tidak pernah disimpan, dan objek lama dihapus SESUDAH yang baru
 * terbukti ada.
 *
 * Nilai setelan adalah `media_files.ulid`. Baris setelan yang absen
 * berarti "ikut bawaan kode": wordmark teks "Flocity" dan
 * `web/public/favicon.ico`. Itu juga keadaan production yang benar
 * sebelum ada yang mengunggah apa pun.
 */
class SiteBrandingService
{
    /**
     * Aset yang sah -> key setelan + kotak maksimal (px) hasil konversi.
     * Favicon 512: cukup untuk ikon layar beranda ponsel, dan browser
     * memperkecilnya sendiri untuk tab. Logo dibatasi tingginya: ia
     * tampil 36-40px di nav dan footer, 240px menyisakan ruang layar
     * retina tanpa menyimpan berkas besar yang tidak pernah dipakai.
     */
    public const ASSETS = [
        'logo' => ['key' => 'site_logo', 'max_width' => 1200, 'max_height' => 240],
        'favicon' => ['key' => 'site_favicon', 'max_width' => 512, 'max_height' => 512],
    ];

    public function __construct(private readonly ImageConversionService $imageConversion) {}

    /**
     * Aset yang sedang dipakai, `null` per aset kalau masih bawaan.
     *
     * @return array<string, MediaFile|null>
     */
    public function current(): array
    {
        $result = [];

        foreach (self::ASSETS as $asset => $config) {
            $ulid = PlatformSettings::get($config['key']);
            $result[$asset] = $ulid === null ? null : MediaFile::where('ulid', $ulid)->first();
        }

        return $result;
    }

    public function replace(string $asset, UploadedFile $file, User $actor, ?string $ipHash): MediaFile
    {
        $config = self::config($asset);

        try {
            $converted = $this->imageConversion->convertToWebp($file, $config['max_width'], $config['max_height']);
        } catch (ImageConversionException $e) {
            throw ValidationException::withMessages(['file' => [$e->getMessage()]]);
        }

        $path = 'branding/'.$asset.'/'.(string) Str::ulid().'.webp';

        Storage::disk('r2')->put($path, $converted['bytes'], ['ContentType' => 'image/webp']);

        if (! Storage::disk('r2')->exists($path)) {
            Storage::disk('r2')->delete($path);

            throw new RuntimeException('Gagal menyimpan gambar ke penyimpanan.');
        }

        $old = $this->current()[$asset];

        try {
            $media = DB::transaction(function () use ($config, $converted, $path, $actor, $ipHash): MediaFile {
                $media = MediaFile::create([
                    'disk' => 'r2',
                    'path' => $path,
                    'mime' => 'image/webp',
                    'size_bytes' => strlen($converted['bytes']),
                    'width' => $converted['width'],
                    'height' => $converted['height'],
                    'checksum' => hash('sha256', $converted['bytes']),
                    'uploaded_by' => $actor->id,
                ]);

                // Audit log beraktor ditulis di sini (`platform_setting.updated`).
                PlatformSettings::put($config['key'], $media->ulid, '', $actor, $ipHash);

                return $media;
            });
        } catch (\Throwable $e) {
            // Baris tidak tersimpan: objek baru di R2 tidak boleh yatim.
            Storage::disk('r2')->delete($path);

            throw $e;
        }

        if ($old !== null) {
            $this->purge($old);
        }

        return $media;
    }

    /**
     * Kembali ke bawaan kode. Objek di R2 dan baris `media_files` ikut
     * dihapus: logo lama yang tertinggal di bucket bisa diunduh selamanya.
     */
    public function remove(string $asset, User $actor, ?string $ipHash): void
    {
        $config = self::config($asset);
        $old = $this->current()[$asset];

        PlatformSettings::put($config['key'], null, '', $actor, $ipHash);

        if ($old !== null) {
            $this->purge($old);
        }
    }

    /**
     * @return array{key: string, max_width: int, max_height: int}
     */
    private static function config(string $asset): array
    {
        return self::ASSETS[$asset] ?? throw new InvalidArgumentException("Aset branding tidak dikenal: {$asset}");
    }

    private function purge(MediaFile $media): void
    {
        $disk = $media->disk;
        $path = $media->path;

        $media->delete();

        Storage::disk($disk)->delete($path);
    }
}
