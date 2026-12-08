<?php

namespace App\Http\Resources;

use App\Models\Entity;
use App\Models\User;
use App\Support\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk entitas di dashboard pengelola (docs/api-contract.md §6
 * "Dashboard entitas"). `id` yang keluar adalah `ulid`, PK auto-increment
 * TIDAK PERNAH ikut (kontrak §3).
 *
 * Flag turunan (kontrak §4) — PENJAWAB TUNGGAL untuk tiap flag adalah
 * `EntityPolicy`/`User::hasEntityPermission()`, dipanggil di sini, bukan
 * dihitung ulang. Frontend tidak pernah menulis `if (role === 'owner')`.
 * `$request->user()` WAJIB ada (resource ini hanya dipakai di balik
 * `auth:api`) — tidak ada null-check di sini sengaja, supaya pemanggilan
 * dari context publik/anon yang tidak punya user akan error keras lebih
 * dulu daripada diam-diam menganggap "tidak bisa apa-apa".
 *
 * @mixin Entity
 */
class EntityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();

        $galleryLimit = PlanLimits::freeGalleryLimit();
        $galleryUsed = $this->whenLoaded(
            'entityMedia',
            fn () => $this->entityMedia->where('collection', 'gallery')->count(),
            fn () => $this->entityMedia()->where('collection', 'gallery')->count()
        );

        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'slug' => $this->slug,
            'category' => $this->whenLoaded('primaryCategory', fn () => [
                'slug' => $this->primaryCategory?->slug,
                'name' => $this->primaryCategory?->name,
            ]),
            'short_description' => $this->short_description,
            'status' => $this->status,
            'is_published' => $this->status === 'published',
            'published_at' => $this->published_at,
            'verification_status' => $this->entityVerification?->status ?? 'unverified',

            // Flag turunan — klien tidak menyusun ulang aturan server
            // (CLAUDE.md "UI & design system"; kontrak §4).
            'can_edit' => $user->hasEntityPermission($this->resource, 'entity.profile.manage'),
            'can_publish' => $user->hasEntityPermission($this->resource, 'entity.publish'),
            'can_upload_photo' => $user->hasEntityPermission($this->resource, 'entity.gallery.manage')
                && $galleryUsed < $galleryLimit,
            'can_manage_members' => $user->hasEntityPermission($this->resource, 'entity.members.manage'),
            'gallery_limit' => $galleryLimit,
            'gallery_used' => $galleryUsed,

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
