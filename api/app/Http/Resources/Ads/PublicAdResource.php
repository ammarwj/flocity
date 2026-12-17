<?php

namespace App\Http\Resources\Ads;

use App\Models\Advertisement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Bentuk iklan untuk PENGUNJUNG (`GET /api/ads`). Daftar putih
 * eksplisit; model tidak pernah diserialisasi utuh.
 *
 * `label` SELALU ada dan selalu `Advertisement::LABEL`. Tidak ada
 * cabang, tidak ada parameter request yang mengubahnya — API tidak
 * punya bentuk "iklan tanpa label" (keputusan user 2026-12-17, PRD
 * §5.5). `AdvertisementLabelTest` memeriksa setiap permukaan yang
 * mengirim iklan.
 *
 * Yang SENGAJA tidak ada: `advertiser` (nama dan kontak pengiklan),
 * `status`, jadwal, `target_url` mentah (klik lewat `click_url` supaya
 * terhitung dan tujuan selalu dibaca dari database), id numerik.
 *
 * @mixin Advertisement
 */
class PublicAdResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $media = $this->mediaFile;
        $entity = $this->targetEntity;

        return [
            'id' => $this->ulid,
            'label' => Advertisement::LABEL,
            'title' => $this->title,
            'placement' => $this->placement,
            'image' => $media ? [
                'url' => Storage::disk($media->disk)->url($media->path),
                'width' => $media->width,
                'height' => $media->height,
            ] : null,
            'target' => $entity !== null
                ? [
                    'type' => 'entity',
                    'entity' => [
                        'slug' => $entity->slug,
                        'name' => $entity->name,
                        'category_slug' => $entity->primaryCategory?->slug,
                    ],
                    'host' => null,
                ]
                : [
                    'type' => 'external',
                    'entity' => null,
                    'host' => parse_url((string) $this->target_url, PHP_URL_HOST) ?: null,
                ],
            'click_url' => route('ads.click', ['ulid' => $this->ulid]),
            'impression_url' => route('ads.impression', ['ulid' => $this->ulid]),
        ];
    }
}
