<?php

namespace App\Http\Requests\PublicServiceReport;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/public-services/{slug}/reports — ANONIM, tanpa token
 * (docs/phase3-progress.md Tahap 6). Daftar tertutup `issue_type`
 * ditulis SATU KALI di sini — bukan daftar bebas, dan bukan duplikasi
 * di tempat lain.
 *
 * `message`/`reporter_name`/`reporter_contact` DITOLAK (422) kalau
 * melewati batas panjang atau bertipe bukan string — TIDAK pernah
 * dipotong diam-diam, dan TIDAK pernah 500 pada payload bertipe salah
 * (pelajaran Phase 2 Tahap 4: `payment_webhooks` yang menerima payload
 * megabyte/bertipe salah dari siapa pun).
 *
 * TIDAK ADA rule untuk `status`/`handled_by`/`handled_at`/`admin_note`
 * — keempatnya SENGAJA tidak dikenal Form Request ini, konsisten
 * dengan pola `StoreRequest` layanan publik (§0.1).
 */
class StoreRequest extends FormRequest
{
    private const ISSUE_TYPES = [
        'nomor_tidak_aktif',
        'alamat_salah',
        'jam_operasional_salah',
        'layanan_sudah_tutup',
        'lainnya',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Audit keamanan 2026-12-10 — byte NUL (`\0`) dan karakter kontrol
     * lain yang menumpang di payload string TIDAK PERNAH boleh lolos
     * diam-diam terpotong ke database (PostgreSQL `text`/`varchar`
     * menolak NUL di level driver untuk sebagian tipe, tapi tidak
     * semua, dan perilakunya tidak boleh bergantung pada itu — gerbang
     * validasi 422 ada SEBELUM baris itu pernah sampai ke query).
     *
     * `message` BOLEH mengandung baris baru (`\n`) — field keterangan
     * multi-baris adalah penggunaan wajar warga yang melapor. `\t`
     * TIDAK diizinkan di mana pun; tidak ada alasan form laporan warga
     * butuh tab literal, dan ia gampang disalahgunakan bersama
     * whitespace lain untuk menyamarkan payload.
     *
     * `reporter_name`/`reporter_contact` TIDAK mengizinkan newline
     * SAMA SEKALI — keduanya field SATU BARIS (nama orang, nomor
     * telepon), bukan keterangan. Nama/kontak yang membawa `\n` adalah
     * percobaan menyuntik baris, bukan data wajar.
     */
    private const CONTROL_CHARS_EXCEPT_NEWLINE = '/[\x00-\x09\x0B-\x1F\x7F]/';

    private const CONTROL_CHARS_INCLUDING_NEWLINE = '/[\x00-\x1F\x7F]/';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'issue_type' => ['required', 'string', 'in:'.implode(',', self::ISSUE_TYPES)],
            'message' => ['required', 'string', 'max:1000', Rule::notRegex(self::CONTROL_CHARS_EXCEPT_NEWLINE)],
            'reporter_name' => ['nullable', 'string', 'max:100', Rule::notRegex(self::CONTROL_CHARS_INCLUDING_NEWLINE)],
            'reporter_contact' => ['nullable', 'string', 'max:100', Rule::notRegex(self::CONTROL_CHARS_INCLUDING_NEWLINE)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'issue_type.required' => 'Jenis masalah wajib dipilih.',
            'issue_type.in' => 'Jenis masalah tidak dikenal.',
            'message.required' => 'Keterangan wajib diisi.',
            'message.max' => 'Keterangan maksimal 1000 karakter.',
            'message.not_regex' => 'Keterangan mengandung karakter yang tidak diperbolehkan.',
            'reporter_name.not_regex' => 'Nama mengandung karakter yang tidak diperbolehkan.',
            'reporter_contact.not_regex' => 'Kontak mengandung karakter yang tidak diperbolehkan.',
        ];
    }
}
