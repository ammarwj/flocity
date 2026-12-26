<?php

namespace App\Http\Resources;

use App\Models\PublicService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk layanan publik untuk PENGUNJUNG ANONIM (docs/phase3-progress.md
 * §0.7). WAJIB ADA: `ulid`/`slug`, `name`, `category`, `description`,
 * `phone`, `alt_phones`, `website_url`, `address`, wilayah (nama+kode, bukan id
 * numerik), `operating_hours`, `source`, `last_verified_at` — dua yang
 * terakhir adalah acceptance criteria, bukan hiasan (§0.9).
 *
 * TIDAK PERNAH ADA di sini: id numerik (`id`, `*_id`), `verified_by`
 * dalam bentuk apa pun, `created_at`/`updated_at`, `search_vector`,
 * `is_published`, `latitude`/`longitude` (§0.0 — kosong, tidak
 * dipakai). `PublicServiceLeakProbeTest` menjaga daftar ini.
 *
 * @mixin PublicService
 */
class PublicServiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'ulid' => $this->ulid,
            'slug' => $this->slug,
            /*
             * Slug AKTIF saat ini — sama nilainya dengan `slug` di
             * atas. Field ini selalu ada, baik model ditemukan lewat
             * slug aktif maupun lewat slug yang diarsipkan
             * (`PublicServiceController::show()`), supaya web tahu
             * kapan harus mengalihkan (docs/phase3-progress.md §0.11).
             * API sendiri TIDAK redirect — hanya memberi informasi ini.
             */
            'canonical_slug' => $this->slug,
            'name' => $this->name,
            'category' => $this->whenLoaded('category', fn () => [
                'slug' => $this->category?->slug,
                'name' => $this->category?->name,
                'icon' => $this->category?->icon,
            ]),
            'description' => $this->description,
            'phone' => $this->phone,
            'alt_phones' => $this->alt_phones,
            'website_url' => $this->website_url,
            'address' => $this->address,
            'region' => [
                'province' => $this->whenLoaded('province', fn () => $this->province ? [
                    'code' => $this->province->code,
                    'name' => $this->province->name,
                ] : null),
                'regency' => $this->whenLoaded('regency', fn () => $this->regency ? [
                    'code' => $this->regency->code,
                    'name' => $this->regency->name,
                ] : null),
                'district' => $this->whenLoaded('district', fn () => $this->district ? [
                    'code' => $this->district->code,
                    'name' => $this->district->name,
                ] : null),
                'village' => $this->whenLoaded('village', fn () => $this->village ? [
                    'code' => $this->village->code,
                    'name' => $this->village->name,
                ] : null),
            ],
            'operating_hours' => $this->operating_hours,
            'source' => $this->source,
            'last_verified_at' => $this->last_verified_at,
        ];
    }
}
