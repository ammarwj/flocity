<?php

namespace App\Http\Resources;

use App\Models\Entity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk entitas untuk PENGUNJUNG ANONIM — direktori dan profil publik
 * (docs/api-contract.md §6 "Publik"). TIDAK PERNAH mengembalikan: email
 * pemilik, `created_by`, `deleted_at`, koordinat privat, `platform_role_id`
 * mentah (kontrak §5). Resource ini SENGAJA punya bentuk lebih sempit
 * dari `EntityResource` dashboard — jangan satukan keduanya, satu
 * resource untuk dua konteks (publik vs pemilik) adalah sumber
 * kebocoran kolom internal yang menunggu.
 *
 * Tidak ada flag `can_*` di sini — pengunjung anonim tidak punya
 * wewenang apa pun untuk ditanyakan.
 *
 * @mixin Entity
 */
class EntityPublicResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'slug' => $this->slug,
            'category' => $this->whenLoaded('primaryCategory', fn () => [
                'slug' => $this->primaryCategory?->slug,
                'name' => $this->primaryCategory?->name,
                'tint' => $this->primaryCategory?->tint,
            ]),
            'short_description' => $this->short_description,
            'is_published' => $this->status === 'published',
            'verification_status' => $this->entityVerification?->status ?? 'unverified',
            'location' => $this->whenLoaded('entityLocation', fn () => $this->entityLocation ? [
                'address' => $this->entityLocation->address,
                'province' => $this->entityLocation->province?->name,
                'regency' => $this->entityLocation->regency?->name,
                'district' => $this->entityLocation->district?->name,
                'village' => $this->entityLocation->village?->name,
            ] : null),
            'links' => $this->whenLoaded('entityLinks', fn () => $this->entityLinks
                ->sortBy('sort_order')
                ->map(fn ($link) => [
                    'type' => $link->type,
                    'value' => $link->value,
                    'label' => $link->label,
                ])->values()),
            'published_at' => $this->published_at,
        ];
    }
}
