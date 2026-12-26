<?php

namespace App\Http\Resources;

use App\Models\EntityBusinessCard;
use App\Models\MediaFile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Kartu nama untuk PENGELOLA; tidak pernah ikut ke response publik.
 *
 * @mixin EntityBusinessCard
 */
class EntityBusinessCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $logo = $this->entity->entityMedia()->with('mediaFile')
            ->where('collection', 'logo')->latest('id')->first()?->mediaFile;

        return [
            'saved' => $this->exists,
            'design' => $this->design,
            'text_color' => $this->text_color,
            'fields' => $this->fields,
            'image_url' => $this->urlOf($this->mediaFile),
            'logo_url' => $this->urlOf($logo),
            'slug' => $this->entity->slug,
        ];
    }

    private function urlOf(?MediaFile $file): ?string
    {
        return $file ? Storage::disk($file->disk)->url($file->path) : null;
    }
}
