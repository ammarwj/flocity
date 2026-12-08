<?php

namespace App\Http\Resources;

use App\Models\EntityMedia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Bentuk satu lampiran galeri entitas di API dashboard. Identifier
 * yang keluar adalah `ulid` milik `media_files` (kontrak §3: "Media" ->
 * `ulid`) — PK auto-increment `entity_media.id`/`media_files.id` TIDAK
 * PERNAH ikut ke JSON.
 *
 * `url` dibangun dari disk `r2` (`Storage::disk('r2')->url()`), bukan
 * path mentah — klien tidak pernah tahu struktur path di bucket.
 *
 * @mixin EntityMedia
 */
class MediaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $mediaFile = $this->mediaFile;

        return [
            'id' => $mediaFile?->ulid,
            'collection' => $this->collection,
            'caption' => $this->caption,
            'sort_order' => $this->sort_order,
            'url' => $mediaFile ? Storage::disk($mediaFile->disk)->url($mediaFile->path) : null,
            'mime' => $mediaFile?->mime,
            'width' => $mediaFile?->width,
            'height' => $mediaFile?->height,
            'size_bytes' => $mediaFile?->size_bytes,
            'created_at' => $mediaFile?->created_at,
        ];
    }
}
