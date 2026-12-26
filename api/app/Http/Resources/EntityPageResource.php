<?php

namespace App\Http\Resources;

use App\Models\EntityPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Isi SATU sub halaman, untuk pengelola dan pembaca publik: tidak ada kolom
 * yang boleh dilihat salah satunya saja. Menu di profil hanya membawa
 * `slug` dan `title` (`EntityPublicResource`).
 *
 * @mixin EntityPage
 */
class EntityPageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'slug' => $this->slug,
            'title' => $this->title,
            'body' => $this->body,
            'image' => $this->mediaFile ? [
                'url' => Storage::disk($this->mediaFile->disk)->url($this->mediaFile->path),
                'width' => $this->mediaFile->width,
                'height' => $this->mediaFile->height,
            ] : null,
            'updated_at' => $this->updated_at,
        ];
    }
}
