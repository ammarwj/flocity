<?php

namespace App\Http\Resources;

use App\Models\FormSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kiriman formulir bentuk DAFTAR: hanya `id` dan `submitted_at`. Isi
 * (nama, email, telepon warga) tidak ikut — halaman daftar tidak perlu
 * data pribadi (§0.5). Class ini TIDAK punya constructor tambahan, jadi
 * aman dipakai lewat `::collection()`. Bentuk detail: `FormSubmissionDetailResource`.
 *
 * @mixin FormSubmission
 */
class FormSubmissionListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'submitted_at' => $this->submitted_at,
        ];
    }
}
