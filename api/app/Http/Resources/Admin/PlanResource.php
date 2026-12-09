<?php

namespace App\Http\Resources\Admin;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk paket di dashboard admin platform (docs/phase2-progress.md
 * Tahap 3). Identifier `ulid` — PK BIGINT tidak pernah ikut (konvensi
 * ERD, kontrak §3). `features` hanya disertakan kalau relasi dimuat,
 * lewat `Admin\FeatureResource` + pivot `value`/`enabled`.
 *
 * @mixin Plan
 */
class PlanResource extends JsonResource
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
            'is_active' => $this->is_active,
            'is_default' => $this->is_default,
            'sort_order' => $this->sort_order,
            'features' => $this->whenLoaded('features', fn () => $this->features->map(fn ($feature) => [
                'key' => $feature->key,
                'name' => $feature->name,
                'type' => $feature->type,
                'unit' => $feature->unit,
                'value' => $feature->pivot->value,
                'enabled' => $feature->pivot->enabled,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
