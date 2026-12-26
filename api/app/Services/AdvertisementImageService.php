<?php

namespace App\Services;

use App\Models\Advertisement;
use App\Models\MediaFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Banner iklan: jalur yang sama dengan galeri entitas
 * (`ImageConversionService` -> WebP -> R2), dan SATU-SATUNYA jalur yang
 * menyentuh objek banner di R2 — termasuk menghapusnya. Objek yang
 * tertinggal di bucket bisa diunduh selamanya (audit Tahap 2).
 */
class AdvertisementImageService
{
    public function __construct(private readonly ImageConversionService $imageConversion) {}

    /**
     * Mengganti banner. Objek lama dihapus SETELAH yang baru terbukti ada.
     */
    public function replace(Advertisement $ad, UploadedFile $file, User $actor): MediaFile
    {
        try {
            $converted = $this->imageConversion->convertForSlot($file, 'ad');
        } catch (ImageConversionException $e) {
            throw ValidationException::withMessages(['file' => [$e->getMessage()]]);
        }

        $path = 'ads/'.$ad->ulid.'/'.(string) Str::ulid().'.webp';

        Storage::disk('r2')->put($path, $converted['bytes'], ['ContentType' => 'image/webp']);

        // Klien/objek yang "sudah tersimpan" bisa berbohong — verifikasi.
        if (! Storage::disk('r2')->exists($path)) {
            Storage::disk('r2')->delete($path);

            throw new RuntimeException('Gagal menyimpan banner ke penyimpanan.');
        }

        $old = $ad->mediaFile;

        $media = DB::transaction(function () use ($ad, $converted, $path, $actor): MediaFile {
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

            $ad->media_file_id = $media->id;
            $ad->save();

            return $media;
        });

        if ($old !== null) {
            $this->purge($old);
        }

        return $media;
    }

    /**
     * Menghapus banner iklan dari R2 dan dari `media_files`, dan
     * mengosongkan `media_file_id`.
     */
    public function remove(Advertisement $ad): void
    {
        $old = $ad->mediaFile;

        if ($old === null) {
            return;
        }

        $ad->media_file_id = null;
        $ad->save();

        $this->purge($old);
    }

    private function purge(MediaFile $media): void
    {
        $disk = $media->disk;
        $path = $media->path;

        $media->delete();

        Storage::disk($disk)->delete($path);
    }
}
