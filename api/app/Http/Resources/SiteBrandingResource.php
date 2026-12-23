<?php

namespace App\Http\Resources;

use App\Models\MediaFile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Logo & favicon situs, dari `SiteBrandingService::current()`.
 *
 * Tiap aset `null` = masih bawaan kode (wordmark teks, `favicon.ico`);
 * web yang memilih bawaannya. Hanya url + dimensi yang keluar: path di
 * bucket, `media_files.id`, dan pengunggahnya tidak (endpoint ini publik).
 * Dimensi ikut supaya web memesan ruang yang benar sebelum gambar dimuat.
 *
 * @property array<string, MediaFile|null> $resource
 */
class SiteBrandingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $out = [];

        foreach ($this->resource as $asset => $media) {
            $out[$asset] = $media === null ? null : [
                'url' => Storage::disk($media->disk)->url($media->path),
                'width' => $media->width,
                'height' => $media->height,
            ];
        }

        return $out;
    }
}
