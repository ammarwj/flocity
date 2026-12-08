<?php

namespace App\Http\Requests\Entity;

use Illuminate\Foundation\Http\FormRequest;

/**
 * DELETE /api/entities/{ulid}/members — kontrak §6 memberi satu bentuk
 * path untuk GET/POST/DELETE (tidak ada `{memberUlid}` di path DELETE),
 * jadi identifier anggota yang dikeluarkan dikirim di body. Form
 * request ini memastikan field hilang berakhir 422 (pesan field jelas)
 * bukan 404 generik dari `firstOrFail()` yang mencari ulid kosong.
 */
class RemoveEntityMemberRequest extends FormRequest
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
            'member' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'member.required' => 'ID pengelola yang dikeluarkan wajib diisi.',
        ];
    }
}
