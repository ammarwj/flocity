<?php

namespace App\Http\Resources\Admin;

use App\Models\EntityVerification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * `entity_verifications` TIDAK punya `ulid` sendiri (ERD §3) — identifier
 * publik yang dipakai di path adalah `ulid` entitasnya (dicatat di
 * laporan tugas sebagai gap). `reviewed_by` diterbitkan sebagai nama,
 * bukan id BIGINT mentah.
 *
 * @mixin EntityVerification
 */
class AdminVerificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'entity_id' => $this->whenLoaded('entity', fn () => $this->entity?->ulid),
            'entity_name' => $this->whenLoaded('entity', fn () => $this->entity?->name),
            'entity_slug' => $this->whenLoaded('entity', fn () => $this->entity?->slug),
            'status' => $this->status,
            'documents' => $this->documents,
            'notes' => $this->notes,
            'reviewed_by' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->name),
            'reviewed_at' => $this->reviewed_at,
            'expires_at' => $this->expires_at,
        ];
    }
}
