<?php

namespace App\Http\Requests\Ads;

use App\Models\Advertisement;
use App\Support\DisplayTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/entities/{ulid}/advertisements dan /{adUlid} (multipart), banner
 * sponsor dari pemilik entitas. Tujuan, pengiklan, dan status sengaja tidak
 * diterima: banner selalu menuju profil entitasnya dan diperiksa admin dulu.
 */
class SaveEntityAdvertisementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:80'],
            'placement' => ['required', 'string', Rule::in(Advertisement::PLACEMENTS)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => [
                'required', 'date_format:Y-m-d', 'after_or_equal:starts_on',
                'after_or_equal:'.DisplayTime::today()->toDateString(),
            ],
            'file' => [$this->route('adUlid') ? 'sometimes' : 'required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,gif'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul wajib diisi.',
            'title.max' => 'Judul maksimal 80 karakter.',
            'placement.*' => 'Pilih tempat tayang.',
            'starts_on.*' => 'Tanggal mulai wajib diisi.',
            'ends_on.required' => 'Tanggal selesai wajib diisi.',
            'ends_on.date_format' => 'Tanggal selesai wajib diisi.',
            'ends_on.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai atau sudah lewat.',
            'file.required' => 'Gambar banner wajib diisi.',
            'file.max' => 'Ukuran berkas maksimal 10MB.',
            'file.mimes' => 'Berkas harus berupa gambar (JPG, PNG, WebP, atau GIF).',
            'file.*' => 'Gambar gagal diunggah. Coba lagi.',
        ];
    }

    /** Hari pertama mulai pukul 00.00, hari terakhir masih tayang penuh. */
    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('starts_on'), DisplayTime::timezone())->startOfDay();
    }

    public function endsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('ends_on'), DisplayTime::timezone())->addDay()->startOfDay();
    }
}
