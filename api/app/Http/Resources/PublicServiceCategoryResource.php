<?php

namespace App\Http\Resources;

use App\Models\PublicServiceCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/public-services/categories (docs/phase3-progress.md
 * Tahap 2). Identifier `slug`, PK auto-increment tidak ikut.
 *
 * @mixin PublicServiceCategory
 */
class PublicServiceCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'icon' => $this->icon,
            'sort_order' => $this->sort_order,
            'is_emergency' => $this->is_emergency,
        ];
    }
}
