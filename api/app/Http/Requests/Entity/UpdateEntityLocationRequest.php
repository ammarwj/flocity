<?php

namespace App\Http\Requests\Entity;

use App\Models\District;
use App\Models\Regency;
use App\Models\Village;
use App\Rules\GoogleMapsUrl;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT /api/entities/{ulid}/location (docs/api-contract.md §6: "wilayah
 * berjenjang + alamat"). Peta DITUNDA (kontrak §1) — tidak ada
 * `latitude`/`longitude` di sini sama sekali, klien tidak bisa
 * mengisinya lewat endpoint ini di Phase 1 (kolomnya tetap ada di
 * schema, hanya belum ada jalur tulis). Jangan tambahkan field peta ke
 * sini tanpa keputusan user yang membuka kembali kontrak §1. `maps_url`
 * bukan itu: hanya tautan keluar, tidak ada koordinat yang dibaca.
 *
 * Wilayah diterima sebagai `code` (kontrak §3), bukan `*_id` BIGINT.
 * Keempatnya `nullable` tapi kalau diisi harus KONSISTEN secara
 * hierarki — diperiksa di `withValidator()` karena aturan "kecamatan X
 * harus anak kabupaten Y" tidak bisa ditulis sebagai rule tunggal per
 * field.
 */
class UpdateEntityLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Orang menempel tautan tanpa `https://`; dilengkapi, bukan ditolak. */
    protected function prepareForValidation(): void
    {
        $url = $this->input('maps_url');

        if (is_string($url) && $url !== '') {
            $this->merge(['maps_url' => 'https://'.preg_replace('#^https?://#i', '', $url)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'address' => ['nullable', 'string', 'max:1000'],
            'maps_url' => ['nullable', 'string', 'max:2048', new GoogleMapsUrl],
            'province_code' => ['nullable', 'string', 'exists:provinces,code'],
            'regency_code' => ['nullable', 'string', 'exists:regencies,code'],
            'district_code' => ['nullable', 'string', 'exists:districts,code'],
            'village_code' => ['nullable', 'string', 'exists:villages,code'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'province_code.exists' => 'Provinsi tidak dikenal.',
            'regency_code.exists' => 'Kabupaten/kota tidak dikenal.',
            'district_code.exists' => 'Kecamatan tidak dikenal.',
            'village_code.exists' => 'Desa/kelurahan tidak dikenal.',
            'maps_url.max' => 'Tautan terlalu panjang. Pakai tautan dari tombol Bagikan di Google Maps.',
            'address.max' => 'Alamat maksimal 1000 karakter.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $this->assertHierarchyConsistent($validator);
        });
    }

    /**
     * `village_code` harus anak dari `district_code` (kalau diisi),
     * `district_code` anak `regency_code`, `regency_code` anak
     * `province_code`. Mencegah data wilayah yang secara geografis
     * mustahil (desa di kabupaten yang salah) lolos tersimpan — masalah
     * kualitas data yang CLAUDE.md "Keamanan"/PRD §11.2 minta dicegah
     * di validasi input, bukan dibiarkan jadi sampah di direktori
     * nasional.
     */
    private function assertHierarchyConsistent($validator): void
    {
        $villageCode = $this->input('village_code');
        $districtCode = $this->input('district_code');
        $regencyCode = $this->input('regency_code');
        $provinceCode = $this->input('province_code');

        if ($villageCode && $districtCode) {
            $village = Village::where('code', $villageCode)->with('district')->first();
            if ($village && $village->district?->code !== $districtCode) {
                $validator->errors()->add('village_code', 'Desa/kelurahan tidak berada di kecamatan yang dipilih.');
            }
        }

        if ($districtCode && $regencyCode) {
            $district = District::where('code', $districtCode)->with('regency')->first();
            if ($district && $district->regency?->code !== $regencyCode) {
                $validator->errors()->add('district_code', 'Kecamatan tidak berada di kabupaten/kota yang dipilih.');
            }
        }

        if ($regencyCode && $provinceCode) {
            $regency = Regency::where('code', $regencyCode)->with('province')->first();
            if ($regency && $regency->province?->code !== $provinceCode) {
                $validator->errors()->add('regency_code', 'Kabupaten/kota tidak berada di provinsi yang dipilih.');
            }
        }
    }
}
