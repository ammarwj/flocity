<?php

namespace App\Http\Resources\Admin;

use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu baris wilayah di daftar admin, beserta rantai induknya supaya
 * desa yang namanya kembar ("Sukamaju" ada di banyak kecamatan) bisa
 * dibedakan tanpa membuka baris lain. Kunci induk yang tidak berlaku
 * untuk jenjang itu bernilai null (provinsi tidak punya induk).
 *
 * Bentuk satu baris sama untuk daftar mana pun; tidak ada varian
 * "detail" lewat argumen constructor (CLAUDE.md Phase 4, Resource
 * `::collection()` mengisi argumen kedua dengan kunci koleksi).
 *
 * @mixin Province|Regency|District|Village
 */
class AdminRegionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $district = $this->resource instanceof Village ? $this->resource->district : null;
        $regency = match (true) {
            $this->resource instanceof District => $this->resource->regency,
            $district !== null => $district->regency,
            default => null,
        };
        $province = match (true) {
            $this->resource instanceof Regency => $this->resource->province,
            $regency !== null => $regency->province,
            default => null,
        };

        return [
            'code' => $this->resource->code,
            'name' => $this->resource->name,
            'province' => self::summary($province),
            'regency' => self::summary($regency),
            'district' => self::summary($district),
        ];
    }

    /**
     * @return array{code: string, name: string}|null
     */
    private static function summary(Province|Regency|District|null $region): ?array
    {
        return $region === null ? null : ['code' => $region->code, 'name' => $region->name];
    }
}
