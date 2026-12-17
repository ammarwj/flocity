<?php

namespace App\Http\Requests\Analytics;

use Illuminate\Foundation\Http\FormRequest;

class ShowAnalyticsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Wewenang dijawab `DailyAnalyticPolicy` di controller.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.date_format' => 'Tanggal awal harus berformat tahun-bulan-tanggal.',
            'to.date_format' => 'Tanggal akhir harus berformat tahun-bulan-tanggal.',
            'to.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
        ];
    }
}
