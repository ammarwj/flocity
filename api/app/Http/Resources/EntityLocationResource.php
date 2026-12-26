<?php

namespace App\Http\Resources;

use App\Models\EntityLocation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET/PUT /api/entities/{ulid}/location (docs/api-contract.md §6).
 * `latitude`/`longitude` SENGAJA diikutkan — ini konteks DASHBOARD
 * (pemilik melihat lokasinya sendiri), bukan profil publik; kolom
 * privat yang dilarang kontrak §5 adalah untuk response PUBLIK.
 * Peta ditunda (kontrak §1): kedua kolom ini akan NULL di Phase 1
 * karena tidak ada jalur yang mengisinya lewat peta, tapi field tetap
 * ada di kontrak kalau nanti diisi manual atau Phase 3 memasang peta.
 *
 * FK wilayah (`province_id` dkk) TIDAK ikut — hanya `code`+`name`
 * (kontrak §3 "wilayah | slug / code"; §5 "kolom internal *_id numerik"
 * dilarang di respons publik, dan prinsip yang sama dipakai di sini
 * supaya dashboard tidak perlu tahu PK numerik wilayah).
 *
 * @mixin EntityLocation
 */
class EntityLocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'address' => $this->address,
            'maps_url' => $this->maps_url,
            'province' => $this->whenLoaded('province', fn () => $this->province ? [
                'code' => $this->province->code, 'name' => $this->province->name,
            ] : null),
            'regency' => $this->whenLoaded('regency', fn () => $this->regency ? [
                'code' => $this->regency->code, 'name' => $this->regency->name,
            ] : null),
            'district' => $this->whenLoaded('district', fn () => $this->district ? [
                'code' => $this->district->code, 'name' => $this->district->name,
            ] : null),
            'village' => $this->whenLoaded('village', fn () => $this->village ? [
                'code' => $this->village->code, 'name' => $this->village->name,
            ] : null),
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
        ];
    }
}
