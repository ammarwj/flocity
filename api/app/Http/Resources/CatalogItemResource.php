<?php

namespace App\Http\Resources;

use App\Models\EntityCatalogItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Bentuk item katalog untuk DASHBOARD pengelola entitas (butuh token +
 * `entity.catalog.manage` untuk menulis, cukup keanggotaan untuk
 * membaca). Field publik `id` = ulid item, TIDAK PERNAH `entity_id`
 * numerik, `media_file_id` numerik, atau `created_at` internal mentah
 * yang tidak perlu dibedakan dari `updated_at` di sini.
 *
 * SENGAJA resource terpisah dari bagian katalog `EntityPublicResource`
 * (publik lebih sempit — lihat `EntityPublicResource` katalog) supaya
 * dua konteks tidak berbagi satu bentuk yang nanti kebocoran satu arah.
 *
 * @mixin EntityCatalogItem
 */
class CatalogItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'type' => $this->type,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'price_note' => $this->price_note,
            'is_available' => $this->is_available,
            'cta' => $this->cta,
            'image' => $this->whenLoaded('mediaFile', fn () => $this->mediaFile ? [
                'id' => $this->mediaFile->ulid,
                'url' => Storage::disk($this->mediaFile->disk)->url($this->mediaFile->path),
            ] : null),
            'sort_order' => $this->sort_order,
            'updated_at' => $this->updated_at,
        ];
    }
}
