<?php

namespace App\Http\Requests\Entity;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/entities/{ulid}/members — undang pengelola baru (docs/api-
 * contract.md §6, PRD §3.3 "satu entitas juga dapat dikelola beberapa
 * akun"). Otorisasi `entity.members.manage` dicek controller via
 * `EntityMemberPolicy::invite()`.
 *
 * Penerima diidentifikasi lewat EMAIL (user harus sudah punya akun Flo
 * City) — PRD tidak menjelaskan alur undang-via-email-belum-terdaftar,
 * dan tidak ada tabel invitation terpisah di docs/erd.md (gap yang
 * tidak dinyatakan di sana), jadi Phase 1 membatasi pada user yang
 * sudah terdaftar. Dicatat sebagai keputusan di laporan tugas, bukan
 * tebakan diam-diam.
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
            'email' => ['required', 'string', 'email', 'exists:users,email'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Email pengelola wajib diisi.',
            'email.exists' => 'Tidak ada akun Flo City dengan email ini. Pengelola harus mendaftar lebih dulu.',
        ];
    }
}
