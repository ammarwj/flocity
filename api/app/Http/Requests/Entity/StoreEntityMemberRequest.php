<?php

namespace App\Http\Requests\Entity;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/entities/{ulid}/members — undang pengelola baru (docs/api-
 * contract.md §6, PRD §3.3 "satu entitas juga dapat dikelola beberapa
 * akun"). Otorisasi `entity.members.manage` dicek controller via
 * `EntityMemberPolicy::invite()`.
 *
 * Penerima diidentifikasi lewat EMAIL. Sejak 2026-12-23 (keputusan user)
 * email itu TIDAK harus sudah terdaftar: `EntityInvitationService`
 * membuatkan akunnya dan mengirim tautan "buat kata sandi". `name`
 * opsional, dipakai hanya untuk akun yang baru dibuat (kosong = bagian
 * email sebelum `@`).
 *
 * `role` dibatasi ke `operator` — role `owner` TIDAK bisa diberikan
 * lewat endpoint ini (EntityPolicy::transferOwnership() terpisah,
 * CLAUDE.md: "hapus entitas, transfer kepemilikan... diputuskan dengan
 * slug role, bukan izin").
 */
class StoreEntityMemberRequest extends FormRequest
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
            'email' => ['required', 'string', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Email pengelola wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ];
    }
}
