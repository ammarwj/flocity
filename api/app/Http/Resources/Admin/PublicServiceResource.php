<?php

namespace App\Http\Resources\Admin;

use App\Models\PublicService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk layanan publik untuk DASHBOARD ADMIN (docs/phase3-progress.md
 * Tahap 3). Tambahan dari `PublicServiceResource` publik: `is_published`,
 * `verified_by` sebagai NAMA (bukan id — relasi `verifier` WAJIB
 * dimuat), dan timestamps. Hanya dikembalikan dari controller di balik
 * `EnsurePlatformStaff` + `PublicServicePolicy` — tidak pernah dari
 * endpoint publik.
 *
 * `can_publish` dan `is_eligible_for_publishing` kenyamanan UI saja —
 * dashboard admin pakai ini untuk sembunyikan/nonaktifkan tombol
 * "Terbitkan", BUKAN gerbang baru. Gate sungguhan tetap
 * `PublicServicePolicy::publish` (permission) dan
 * `PublicService::isEligibleForPublishing()` di service (source +
 * last_verified_at) — dua-duanya dicek ulang di endpoint publish,
 * terlepas dari apa yang resource ini tampilkan.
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
            'name' => $this->name,
            'category' => $this->whenLoaded('category', fn () => [
                'slug' => $this->category?->slug,
                'name' => $this->category?->name,
                'icon' => $this->category?->icon,
                'is_emergency' => $this->category?->is_emergency,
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
            'is_published' => $this->is_published,
            'verified_by' => $this->whenLoaded('verifier', fn () => $this->verifier?->name),
            'can_publish' => (bool) $request->user()?->hasPlatformPermission('public_services.publish'),
            /*
             * Audit `qa` 2026-12-10: `view()` sekarang longgar
             * (`manage` ATAU `publish`), jadi web butuh flag terpisah
             * untuk tahu field mana yang BOLEH ditulis oleh aktor yang
             * sedang login — admin `publish`-only melihat halaman ini
             * tapi `PUT`/`DELETE` miliknya tetap 403 (policy tidak
             * berubah). Pola sama dengan `can_publish` di atas:
             * kenyamanan UI, bukan gerbang baru.
             */
            'can_manage' => (bool) $request->user()?->hasPlatformPermission('public_services.manage'),
            'is_eligible_for_publishing' => $this->resource->isEligibleForPublishing(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
