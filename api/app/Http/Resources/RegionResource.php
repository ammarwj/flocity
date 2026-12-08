<?php

namespace App\Http\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk satu baris wilayah (province/regency/district/village) di
 * endpoint publik berjenjang (docs/api-contract.md §6). Identifier
 * `code` (kontrak §3: "Kategori, wilayah | slug / code"), bukan `id`
 * BIGINT — kode wilayah Kemendagri yang sudah unik dan stabil (ERD §4),
 * jadi tidak perlu `ulid` tambahan.
 *
 * Satu resource dipakai untuk keempat level karena bentuknya identik
 * (`code`, `name`) — model berbeda (Province/Regency/District/Village)
 * tapi serializer yang sama persis tidak perlu diduplikasi empat kali.
 *
 * @mixin Model
 */
class RegionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
        ];
    }
}
