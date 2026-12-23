<?php

namespace App\Http\Resources\Admin;

use App\Models\FooterLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tautan footer di dashboard admin: termasuk yang disembunyikan dan
 * urutannya. Resource terpisah dari `FooterLinkResource`, bukan satu
 * resource dengan argumen posisi (CLAUDE.md Phase 4).
 *
 * @mixin FooterLink
 */
class AdminFooterLinkResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'ulid' => $this->ulid,
            'type' => $this->type,
            'value' => $this->value,
            'label' => $this->label,
            'sort_order' => $this->sort_order,
            'is_published' => $this->is_published,
        ];
    }
}
