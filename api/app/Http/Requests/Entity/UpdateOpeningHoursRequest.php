<?php

namespace App\Http\Requests\Entity;

use App\Http\Requests\Concerns\ValidatesOperatingHours;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** PUT /api/entities/{ulid}/hours. `operating_hours` null = dikosongkan. */
class UpdateOpeningHoursRequest extends FormRequest
{
    use ValidatesOperatingHours;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['operating_hours' => ['present', 'nullable', 'array']] + $this->operatingHoursRules();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $v) => $this->rejectUnknownOperatingHoursKeys($v));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'operating_hours.*.open.*' => 'Isi jam buka.',
            'operating_hours.*.close.*' => 'Isi jam tutup.',
        ];
    }
}
