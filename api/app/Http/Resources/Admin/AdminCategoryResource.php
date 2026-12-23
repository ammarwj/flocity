<?php

namespace App\Http\Resources\Admin;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Identifier `slug` (docs/api-contract.md §3 — kategori pakai slug).
 * `parent` diterbitkan sebagai slug induk, bukan `parent_id` BIGINT.
 *
 * @mixin Category
 */
class AdminCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'parent' => $this->whenLoaded('parent', fn () => $this->parent?->slug),
            'tint' => $this->tint,
            'icon' => $this->icon,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
        ];
    }
}
