<?php

namespace App\Http\Resources;

use App\Models\FooterLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tautan footer publik (`GET /api/footer-links`). Sudah tersaring terbit
 * dan terurut dari server, jadi `sort_order`/`is_published` tidak ikut
 * (pola `FaqResource`).
 *
 * TANPA constructor kustom dan tidak pernah dipakai dengan argumen kedua
 * pada `::collection()` (CLAUDE.md Phase 4).
 *
 * @mixin FooterLink
 */
class FooterLinkResource extends JsonResource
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
        ];
    }
}
