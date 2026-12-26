<?php

namespace App\Http\Resources;

use App\Models\EntityForm;
use App\Models\FormSubmission;
use App\Models\User;
use App\Services\EntityFormService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Formulir untuk DASHBOARD pengelola (butuh token; cukup keanggotaan
 * untuk membaca susunannya). TERPISAH dari `PublicFormResource`.
 *
 * `submissions_count` hanya ada untuk pembaca ber-`submissions.view`
 * (null untuk yang lain): hitungan kiriman adalah informasi tentang
 * data pribadi warga dan mengikuti gerbang yang sama (§0.5 poin 1).
 *
 * Flag turunan — klien TIDAK menyusun ulang aturan server:
 * `can_edit`, `can_view_submissions`, `can_delete_submissions`
 * (hak OWNER, bukan izin), `can_export_submissions` (hak OWNER yang
 * sama), `is_accepting_submissions` (aktif DAN
 * masih dalam batas paket — jawaban `EntityFormService`).
 *
 * @mixin EntityForm
 */
class EntityFormResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();

        /** @var EntityForm $form */
        $form = $this->resource;
        $entity = $form->entity;

        $canView = $user->hasEntityPermission($entity, 'entity.forms.submissions.view');

        return [
            'id' => $this->ulid,
            'slug' => $this->slug,
            'kind' => $this->kind,
            'name' => $this->name,
            'description' => $this->description,
            'success_message' => $this->success_message,
            'is_active' => $this->is_active,
            'is_accepting_submissions' => app(EntityFormService::class)->isAcceptingSubmissions($form),
            'fields' => $this->whenLoaded('fields', fn () => $this->fields->map(fn ($f) => [
                'id' => $f->ulid,
                'type' => $f->type,
                'label' => $f->label,
                'help_text' => $f->help_text,
                'is_required' => $f->is_required,
                'options' => $f->options,
                'sort_order' => $f->sort_order,
            ])->values()),
            'submissions_count' => $canView ? $form->submissions()->count() : null,

            // Isian formulir kontak tetap; saklarnya lewat `/contact-form`.
            'can_edit' => ! $form->isContact() && $user->hasEntityPermission($entity, 'entity.forms.manage'),
            'can_view_submissions' => $canView,
            'can_delete_submissions' => $user->entityMembershipFor($entity)?->isRole('owner') ?? false,
            'can_export_submissions' => $user->can('export', [FormSubmission::class, $form]),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
