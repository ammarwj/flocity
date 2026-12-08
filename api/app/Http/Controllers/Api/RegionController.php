<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\RegionResource;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;

/**
 * Wilayah berjenjang PUBLIK tanpa token (docs/api-contract.md §6).
 * Peta ditunda (kontrak §1) — Phase 1 lokasi dipilih lewat empat
 * dropdown berjenjang dari data ter-seed, endpoint inilah yang
 * memasok opsinya. Beda dari
 * `App\Http\Controllers\Api\Admin\RegionController` (ubah nama, butuh
 * `regions.manage`).
 */
class RegionController extends Controller
{
    public function provinces()
    {
        return RegionResource::collection(Province::orderBy('name')->get());
    }

    public function regencies(string $provinceCode)
    {
        $province = Province::where('code', $provinceCode)->firstOrFail();

        return RegionResource::collection($province->regencies()->orderBy('name')->get());
    }

    public function districts(string $regencyCode)
    {
        $regency = Regency::where('code', $regencyCode)->firstOrFail();

        return RegionResource::collection($regency->districts()->orderBy('name')->get());
    }

    public function villages(string $districtCode)
    {
        $district = District::where('code', $districtCode)->firstOrFail();

        return RegionResource::collection($district->villages()->orderBy('name')->get());
    }
}
