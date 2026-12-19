<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreFaqRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: faqs.manage, dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:255'],
            // 2000 karakter: jawaban FAQ adalah satu-dua paragraf, bukan
            // artikel. Batas yang ditegakkan server, bukan `maxlength`
            // di input — klien bisa berbohong.
            'answer' => ['required', 'string', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_published' => ['nullable', 'boolean'],
        ];
    }
}
