<?php

namespace App\Http\Requests\Admin;

use App\Rules\MidtransFinishUrlTemplate;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePaymentSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: super admin, dicek di controller.
    }

    /**
     * `finish_url` kosong/null = kembali ke default kode, bukan "tanpa
     * finish URL": tanpa nilai, pembeli dikirim ke Finish Redirect URL di
     * dashboard Midtrans, yang milik flo-event.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'finish_url' => ['present', 'nullable', new MidtransFinishUrlTemplate],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('finish_url'))) {
            $trimmed = trim($this->input('finish_url'));
            $this->merge(['finish_url' => $trimmed === '' ? null : $trimmed]);
        }
    }
}
