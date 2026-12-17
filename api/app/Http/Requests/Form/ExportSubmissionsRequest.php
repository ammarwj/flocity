<?php

namespace App\Http\Requests\Form;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Ekspor kiriman formulir. Rentang tanggal opsional (inklusif, zona
 * waktu analitik), tetapi kalau keduanya diberikan lebarnya dibatasi
 * `forms.export_max_range_days`. Gerbang kepemilikan (owner saja) di
 * controller lewat `FormSubmissionPolicy::export()`; batas jumlah baris
 * ditegakkan `FormSubmissionExportService`.
 */
class ExportSubmissionsRequest extends FormRequest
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
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $from = $this->input('from');
                $to = $this->input('to');
                $max = (int) config('forms.export_max_range_days');

                if ($from && $to && Carbon::parse($from)->diffInDays(Carbon::parse($to)) > $max) {
                    $validator->errors()->add('to', "Rentang tanggal ekspor maksimal {$max} hari.");
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.date_format' => 'Tanggal awal harus berformat TTTT-BB-HH.',
            'to.date_format' => 'Tanggal akhir harus berformat TTTT-BB-HH.',
            'to.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
        ];
    }
}
