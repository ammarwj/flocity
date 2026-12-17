<?php

namespace App\Http\Resources\Ads;

use App\Models\Advertiser;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pengiklan untuk dashboard admin. `contact` (data pribadi) HANYA ada
 * di sini — tidak pernah di `PublicAdResource`.
 *
 * @mixin Advertiser
 */
class AdvertiserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'ulid' => $this->ulid,
            'name' => $this->name,
            'contact' => $this->contact,
            'entity' => $this->whenLoaded('entity', fn () => $this->entity ? [
                'ulid' => $this->entity->ulid,
                'slug' => $this->entity->slug,
                'name' => $this->entity->name,
            ] : null),
            'is_active' => $this->is_active,
            'advertisements_count' => $this->whenCounted('advertisements'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
