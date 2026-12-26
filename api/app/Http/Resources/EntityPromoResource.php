<?php

namespace App\Http\Resources;

use App\Models\EntityPromo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Banner promo untuk PENGELOLA. `phase` dijawab server; klien tidak
 * membandingkan tanggal sendiri. Bentuk publiknya di `EntityPublicResource`.
 *
 * @mixin EntityPromo
 */
class EntityPromoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'title' => $this->title,
            'url' => $this->url,
            'image' => $this->mediaFile ? [
                'url' => Storage::disk($this->mediaFile->disk)->url($this->mediaFile->path),
                'width' => $this->mediaFile->width,
                'height' => $this->mediaFile->height,
            ] : null,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on->toDateString(),
            'phase' => $this->phase(),
        ];
    }
}
