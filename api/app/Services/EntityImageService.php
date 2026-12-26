<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\MediaFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Menyimpan satu gambar milik entitas (konversi WebP, R2, baris
 * `media_files`) dan membuangnya lagi. Batas ukuran dibaca dari
 * `config/media.php` menurut `$slot`, yang juga menjadi nama foldernya.
 */
class EntityImageService
{
    public function __construct(private readonly ImageConversionService $imageConversion) {}

    /** @param  string  $field  nama isian formulir untuk pesan 422 */
    public function store(Entity $entity, UploadedFile $file, string $slot, int $userId, string $field = 'image'): MediaFile
    {
        try {
            $converted = $this->imageConversion->convertForSlot($file, $slot);
        } catch (ImageConversionException $e) {
            throw ValidationException::withMessages([$field => [$e->getMessage()]]);
        }

        $path = "entities/{$entity->ulid}/{$slot}/".Str::ulid().'.webp';

        if (! Storage::disk('r2')->put($path, $converted['bytes'], ['ContentType' => 'image/webp'])) {
            throw new RuntimeException("Gambar [{$slot}] gagal ditulis ke R2.");
        }

        return MediaFile::create([
            'disk' => 'r2',
            'path' => $path,
            'mime' => 'image/webp',
            'size_bytes' => strlen($converted['bytes']),
            'width' => $converted['width'],
            'height' => $converted['height'],
            'checksum' => hash('sha256', $converted['bytes']),
            'uploaded_by' => $userId,
        ]);
    }

    /** Panggil SESUDAH transaksi yang melepas rujukannya berhasil. */
    public function discard(?MediaFile $file): void
    {
        if ($file === null) {
            return;
        }

        $file->delete();
        Storage::disk($file->disk)->delete($file->path);
    }
}
