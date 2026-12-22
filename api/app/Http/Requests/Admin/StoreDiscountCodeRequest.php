<?php

namespace App\Http\Requests\Admin;

use App\Models\DiscountCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreDiscountCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: discount_codes.manage, dicek di controller.
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => DiscountCode::normalize($this->input('code'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Sudah dinormalkan ke huruf besar, jadi "hemat10" dan "HEMAT10" bentrok.
            'code' => ['required', 'string', 'regex:/^[A-Z0-9-]{3,32}$/', 'unique:discount_codes,code'],
        ] + DiscountCodeRules::editable(partial: false);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return DiscountCodeRules::messages();
    }

    public function after(): array
    {
        return [
            fn (Validator $validator) => DiscountCodeRules::crossFieldCheck($this, $validator, null),
        ];
    }
}
