<?php

namespace App\Http\Resources;

use App\Models\Faq;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * FAQ publik (`GET /api/faqs`). Identifier `ulid` (kontrak §3) — PK
 * auto-increment tidak ikut.
 *
 * `sort_order` dan `is_published` sengaja TIDAK diterbitkan: daftar
 * sudah tiba terurut dari server dan sudah tersaring terbit, jadi
 * mengirim keduanya hanya mengundang pembaca kedua yang mengurutkan
 * atau menyaring ulang di klien (CLAUDE.md "klien tidak menyusun ulang
 * aturan server").
 *
 * TANPA constructor kustom dan TIDAK pernah dipakai dengan argumen
 * kedua pada `::collection()` — argumen posisi pada Resource ditempati
 * kunci koleksi oleh `mapInto`, dan itu sudah pernah membocorkan bentuk
 * detail mulai baris kedua (CLAUDE.md Phase 4).
 *
 * @mixin Faq
 */
class FaqResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'ulid' => $this->ulid,
            'question' => $this->question,
            'answer' => $this->answer,
        ];
    }
}
