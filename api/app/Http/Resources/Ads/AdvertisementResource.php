<?php

namespace App\Http\Resources\Ads;

use App\Models\Advertisement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Bentuk iklan untuk DASHBOARD ADMIN. Hanya dari controller di balik
 * `platform.staff` + `AdvertisementPolicy`. Tetap membawa `label`:
 * admin harus melihat persis kata yang akan dilihat pengunjung.
 *
 * `is_live` dijawab `Advertisement::scopeLive()` (penjawab tunggal),
 * bukan dihitung ulang dari tanggal di sini. `schedule_phase`
 * diturunkan dari tanggal hanya untuk menampilkan "belum mulai"/
 * "berakhir" — bukan jawaban "boleh tayang".
 *
 * @mixin Advertisement
 */
class AdvertisementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $media = $this->mediaFile;
        $user = $request->user();

        return [
            'ulid' => $this->ulid,
            'label' => Advertisement::LABEL,
            'title' => $this->title,
            'placement' => $this->placement,
            'status' => $this->status,
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'is_live' => Advertisement::query()->live()->whereKey($this->id)->exists(),
            'schedule_phase' => $this->schedulePhase(),
            'target_url' => $this->target_url,
            'target_entity' => $this->whenLoaded('targetEntity', fn () => $this->targetEntity ? [
                'ulid' => $this->targetEntity->ulid,
                'slug' => $this->targetEntity->slug,
                'name' => $this->targetEntity->name,
                'status' => $this->targetEntity->status,
            ] : null),
            'advertiser' => $this->whenLoaded('advertiser', fn () => [
                'ulid' => $this->advertiser->ulid,
                'name' => $this->advertiser->name,
                'is_active' => $this->advertiser->is_active,
            ]),
            // Terisi = dibuat pemilik entitas ini, bukan oleh admin.
            'owner_entity' => $this->whenLoaded('ownerEntity', fn () => $this->ownerEntity ? [
                'ulid' => $this->ownerEntity->ulid,
                'name' => $this->ownerEntity->name,
            ] : null),
            'review_note' => $this->review_note,
            'image' => $media ? [
                'url' => Storage::disk($media->disk)->url($media->path),
                'width' => $media->width,
                'height' => $media->height,
                'size_bytes' => $media->size_bytes,
            ] : null,
            'can_manage' => (bool) $user?->hasPlatformPermission('ads.manage'),
            'can_publish' => (bool) $user?->hasPlatformPermission('ads.publish'),
            'can_reject' => $this->owner_entity_id !== null && $this->status === 'draft'
                && (bool) $user?->hasPlatformPermission('ads.publish'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
