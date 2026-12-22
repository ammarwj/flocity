<?php

namespace App\Http\Resources\Admin;

use App\Models\DiscountCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kode diskon di dashboard admin. `redeemed_count` = entitas yang sudah
 * melunasi dengan kode ini; `held_count` = entitas yang sedang menahan
 * kuota (invoice menunggu, belum jatuh tempo). Keduanya dihitung query
 * (`withCount`) di controller, jadi resource ini tidak menjalankan query.
 *
 * @mixin DiscountCode
 */
class AdminDiscountCodeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'code' => $this->code,
            'description' => $this->description,
            'type' => $this->type,
            'value' => $this->value,
            'billing_period' => $this->billing_period,
            'max_redemptions' => $this->max_redemptions,
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'is_active' => $this->is_active,
            'plans' => $this->whenLoaded('plans', fn () => $this->plans
                ->map(fn ($plan) => ['id' => $plan->ulid, 'name' => $plan->name])
                ->values()),
            'redeemed_count' => (int) ($this->redeemed_count ?? 0),
            'held_count' => (int) ($this->held_count ?? 0),
            'state' => $this->state(),
            'created_at' => $this->created_at,
        ];
    }

    /**
     * Keadaan untuk dibaca admin, dengan aturan yang sama dengan
     * `DiscountCodeResolver`: dimatikan, belum mulai, berakhir, kuota
     * habis (lunas + tertahan), atau bisa dipakai.
     */
    private function state(): string
    {
        $now = now();

        return match (true) {
            ! $this->is_active => 'inactive',
            $this->starts_at !== null && $this->starts_at->greaterThan($now) => 'scheduled',
            $this->ends_at !== null && $this->ends_at->lessThanOrEqualTo($now) => 'ended',
            $this->max_redemptions !== null
                && ((int) ($this->redeemed_count ?? 0) + (int) ($this->held_count ?? 0)) >= $this->max_redemptions => 'exhausted',
            default => 'active',
        };
    }
}
