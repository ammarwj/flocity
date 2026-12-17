<?php

namespace App\Http\Requests\Ads;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST/PUT /api/admin/advertisers. Gate sesungguhnya
 * (`ads.manage`) di `AdvertiserPolicy`, dipanggil controller.
 * `contact` memuat data pribadi, jadi bentuknya DAFTAR TERTUTUP dengan
 * batas panjang — bukan JSON bebas yang bisa menampung apa saja.
 */
class StoreAdvertiserRequest extends FormRequest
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
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:150'],
            'contact' => ['sometimes', 'nullable', 'array:name,phone,email,notes'],
            'contact.name' => ['nullable', 'string', 'max:150'],
            'contact.phone' => ['nullable', 'string', 'max:30'],
            'contact.email' => ['nullable', 'email:rfc', 'max:255'],
            'contact.notes' => ['nullable', 'string', 'max:1000'],
            'entity' => ['sometimes', 'nullable', 'string', 'size:26', 'exists:entities,ulid'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
