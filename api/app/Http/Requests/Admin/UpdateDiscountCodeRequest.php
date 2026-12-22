<?php

namespace App\Http\Requests\Admin;

use App\Models\DiscountCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateDiscountCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: discount_codes.manage, dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return DiscountCodeRules::editable(partial: true);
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
            function (Validator $validator): void {
                $current = $this->route('discountCode');
                DiscountCodeRules::crossFieldCheck($this, $validator, $current instanceof DiscountCode ? $current : null);
            },
        ];
    }
}
