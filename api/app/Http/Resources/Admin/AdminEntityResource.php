<?php

namespace App\Http\Resources\Admin;

use App\Models\Entity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk entitas di dashboard admin platform. `id` BIGINT TIDAK ikut
 * (docs/api-contract.md §3). `verification_status` dibaca dari relasi
 * `entityVerification` TANPA menyentuh subscription/plan apa pun — lihat
 * invarian "Verified tidak pernah diturunkan dari paket" (CLAUDE.md).
 *
 * @mixin Entity
 */
class AdminEntityResource extends JsonResource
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
            'status' => $this->status,
            'primary_category' => $this->whenLoaded('primaryCategory', fn () => $this->primaryCategory?->slug),
            // Bukan `whenLoaded($rel, fn, default)`: kalau relasinya
            // ter-load tetapi NULL (entitas belum pernah mengajukan),
            // Laravel mengembalikan null tanpa memanggil closure, jadi
            // fallback 'unverified' tidak pernah jalan dan web menerima
            // null di field yang kontraknya enum.
            'verification_status' => $this->relationLoaded('entityVerification')
                ? ($this->entityVerification?->status ?? 'unverified')
                : 'unverified',
            'created_at' => $this->created_at,
        ];
    }
}
