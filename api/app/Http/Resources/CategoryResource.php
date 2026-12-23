<?php

namespace App\Http\Resources;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pohon kategori publik (docs/api-contract.md §6: `GET /api/categories`).
 * Identifier `slug` (kontrak §3), PK auto-increment tidak ikut.
 *
 * @mixin Category
 */
class CategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'tint' => $this->tint,
            'icon' => $this->icon,
            'sort_order' => $this->sort_order,
            'children' => $this->whenLoaded('children', fn () => CategoryResource::collection(
                $this->children->where('is_active', true)->sortBy('sort_order')->values()
            )),
        ];
    }
}
