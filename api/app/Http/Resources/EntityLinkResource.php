<?php

namespace App\Http\Resources;

use App\Models\EntityLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu baris kontak/media sosial entitas (GET/PUT
 * /api/entities/{ulid}/links, docs/api-contract.md §6). `id` BIGINT
 * tidak diekspos — baris link tidak muncul sebagai resource mandiri di
 * URL mana pun (kontrak §3 identifier), jadi tidak diberi `ulid`; klien
 * mengidentifikasi baris lewat `type`, yang memang unik per entitas
 * secara operasional (lihat `EntityLinkController::update()`).
 *
 * @mixin EntityLink
 */
class EntityLinkResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'type' => $this->type,
            'value' => $this->value,
            'label' => $this->label,
            'sort_order' => $this->sort_order,
        ];
    }
}
