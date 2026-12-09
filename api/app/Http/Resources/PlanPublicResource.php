<?php

namespace App\Http\Resources;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk paket untuk halaman harga publik (`GET /api/plans`,
 * docs/api-contract.md §6 "Publik"). Resource TERPISAH dari
 * `Admin\PlanResource` — audiens berbeda: ini dilihat pengunjung
 * anonim, jadi tidak ikut `is_active` (hanya paket aktif yang pernah
 * sampai di sini, lihat `PlanController::index`), tidak ikut
 * `created_at`/`updated_at`, dan tidak pernah PK auto-increment —
 * identifier publik `ulid` (kontrak §3), sama yang dipakai body
 * `POST /api/entities/{ulid}/checkout`.
 *
 * `is_default` diterbitkan supaya frontend bisa menandai paket gratis
 * TANPA menebak nama/slug-nya (CLAUDE.md "tidak ada nama paket di
 * dalam kode").
 *
 * @mixin Plan
 */
class PlanPublicResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'price_monthly' => $this->price_monthly,
            'price_yearly' => $this->price_yearly,
            'is_default' => $this->is_default,
            'sort_order' => $this->sort_order,
            'features' => $this->whenLoaded('features', fn () => $this->features->map(fn ($feature) => [
                'key' => $feature->key,
                'name' => $feature->name,
                'type' => $feature->type,
                'unit' => $feature->unit,
                'value' => $feature->pivot->value,
                'enabled' => $feature->pivot->enabled,
            ])->values()),
        ];
    }
}
