<?php

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk user di dashboard admin platform. `platform_role_id` mentah
 * TIDAK ikut (docs/api-contract.md §5) — `platform_role` lewat relasi
 * jadi slug, dan `is_platform_staff` flag turunan (§4).
 *
 * @mixin User
 */
class AdminUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'email' => $this->email,
            'status' => $this->status,
            'platform_role' => $this->platformRole?->slug,
            'is_platform_staff' => $this->isPlatformStaff(),
            'created_at' => $this->created_at,
        ];
    }
}
