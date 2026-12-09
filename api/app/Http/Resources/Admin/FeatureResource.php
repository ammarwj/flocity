<?php

namespace App\Http\Resources\Admin;

use App\Models\Feature;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk feature key di dashboard admin platform
 * (docs/phase2-progress.md Tahap 3). `key` adalah satu-satunya hal
 * yang kode runtime kenal (`FeatureResolver`) — endpoint ini hanya
 * untuk admin mengelola katalog feature key, bukan nilainya per paket
 * (nilai per paket ada di `plan_features`, lihat `PlanResource`).
 *
 * @mixin Feature
 */
class FeatureResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'key' => $this->key,
            'name' => $this->name,
            'type' => $this->type,
            'unit' => $this->unit,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
