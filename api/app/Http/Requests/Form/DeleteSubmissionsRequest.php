<?php

namespace App\Http\Requests\Form;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Hapus kiriman sekaligus. Gerbang kepemilikan (owner saja) di
 * controller lewat `FormSubmissionPolicy::deleteMany()`; kecocokan
 * tiap ULID dengan formulir ditegakkan `FormSubmissionService`.
 */
class DeleteSubmissionsRequest extends FormRequest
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
            'submissions' => ['required', 'array', 'min:1', 'max:100'],
            'submissions.*' => ['required', 'string', 'size:26', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'submissions.required' => 'Pilih minimal satu kiriman.',
            'submissions.max' => 'Maksimal 100 kiriman sekali hapus.',
        ];
    }
}
