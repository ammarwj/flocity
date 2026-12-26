<?php

namespace App\Http\Resources\Ads;

use App\Models\Advertisement;
use App\Support\DisplayTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Banner sponsor untuk PEMILIK entitasnya. `state` dijawab server supaya
 * klien tidak menebak "sedang tayang" dari tanggal dan paket.
 *
 * @mixin Advertisement
 */
class EntityAdvertisementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $media = $this->mediaFile;

        return [
            'id' => $this->ulid,
            'label' => Advertisement::LABEL,
            'title' => $this->title,
            'placement' => $this->placement,
            'state' => $this->ownerState(),
            'review_note' => $this->review_note,
            'starts_on' => DisplayTime::local($this->starts_at)->toDateString(),
            'ends_on' => DisplayTime::local($this->ends_at)->subSecond()->toDateString(),
            'image' => $media ? [
                'url' => Storage::disk($media->disk)->url($media->path),
                'width' => $media->width,
                'height' => $media->height,
            ] : null,
            'impressions' => (int) $this->impressions,
            'clicks' => (int) $this->clicks,
        ];
    }

    /** @return 'live'|'ended'|'review'|'rejected'|'paused'|'scheduled'|'unpublished'|'blocked'|'over_plan' */
    private function ownerState(): string
    {
        $phase = $this->schedulePhase();

        return match (true) {
            $phase === 'ended' => 'ended',
            $this->status === 'draft' => 'review',
            $this->status !== 'active' => $this->status,
            $phase === 'scheduled' => 'scheduled',
            Advertisement::query()->live()->whereKey($this->id)->exists() => 'live',
            $this->ownerEntity?->status !== 'published' => 'unpublished',
            ! $this->advertiser->is_active => 'blocked',
            default => 'over_plan',
        };
    }
}
