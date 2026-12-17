<?php

namespace App\Http\Resources;

use App\Models\FormSubmission;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kiriman formulir untuk pengelola ber-`submissions.view` SAJA — tidak
 * ada Resource publik untuk kiriman (§0.5 poin 8).
 *
 * Bentuk DETAIL: isi per field (label, jenis, nilai) plus `can_delete`.
 * Bentuk DAFTAR ada di `FormSubmissionListResource` — dua class, bukan
 * flag constructor: argumen posisi kedua ditimpa kunci koleksi oleh
 * `::collection()` dan membocorkan isi di baris indeks 1 ke atas.
 *
 * TIDAK PERNAH: `ip_hash`, `id`/`form_id`/`entity_id` numerik.
 *
 * @mixin FormSubmission
 */
class FormSubmissionDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();

        return [
            'id' => $this->ulid,
            'submitted_at' => $this->submitted_at,
            'form' => [
                'id' => $this->form->ulid,
                'slug' => $this->form->slug,
                'name' => $this->form->name,
            ],
            'answers' => collect($this->data)->map(fn ($answer) => [
                'label' => $answer['label'] ?? null,
                'type' => $answer['type'] ?? null,
                'value' => $answer['value'] ?? null,
            ])->values(),
            'can_delete' => $user->entityMembershipFor($this->entity)?->isRole('owner') ?? false,
        ];
    }
}
