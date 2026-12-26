<?php

namespace App\Http\Requests\Admin\PublicService;

use App\Http\Requests\Concerns\AddsUrlScheme;
use App\Http\Requests\Concerns\ValidatesOperatingHours;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * POST /api/admin/public-services (docs/phase3-progress.md Tahap 3).
 * Gate sesungguhnya (`public_services.manage`) dicek di controller
 * lewat `PublicServicePolicy`, bukan di sini.
 *
 * TIDAK ADA rule untuk `is_published`, `last_verified_at`, `verified_by`
 * — ketiganya SENGAJA tidak dikenal Form Request ini (§0.1), jadi
 * controller tidak bisa menulisnya lewat `$request->validated()` /
 * `safe()` walau klien menyelipkannya di payload.
 */
class StoreRequest extends FormRequest
{
    use AddsUrlScheme, ValidatesOperatingHours;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->addUrlScheme('website_url');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'exists:public_service_categories,slug'],
            'description' => ['nullable', 'string', 'max:5000'],
            'phone' => ['required', 'string', 'max:30'],
            'website_url' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'address' => ['nullable', 'string', 'max:1000'],
            'source' => ['nullable', 'string', 'max:255'],
            'province_code' => ['nullable', 'string', 'exists:provinces,code'],
            'regency_code' => ['nullable', 'string', 'exists:regencies,code'],
            'district_code' => ['nullable', 'string', 'exists:districts,code'],
            'village_code' => ['nullable', 'string', 'exists:villages,code'],
        ], $this->altPhonesRules(), $this->operatingHoursRules());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.required' => 'Nomor telepon wajib diisi.',
            'category.exists' => 'Kategori tidak dikenal.',
            'website_url.url' => 'Alamat situs tidak valid. Contoh: https://dinkes.kupangkota.go.id',
            'website_url.max' => 'Alamat situs terlalu panjang.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $v) => $this->rejectUnknownOperatingHoursKeys($v));
    }
}
