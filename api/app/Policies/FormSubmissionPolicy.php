<?php

namespace App\Policies;

use App\Models\EntityForm;
use App\Models\FormSubmission;
use App\Models\User;

/**
 * Kiriman formulir — data pribadi warga (PRD §6.8, §11.4).
 *
 * BACA (`viewAny`, `view`): izin per-anggota `entity.forms.submissions.view`
 * — deny > grant > role lewat `PermissionResolver`. Staf platform
 * (termasuk super admin) TIDAK punya jalur lain: mereka bukan pengelola
 * entitas, dan "dua sumbu role terpisah" tidak mengenal pengecualian
 * untuk sumbu yang lebih tinggi.
 *
 * HAPUS (`delete`, `deleteMany`) dan EKSPOR (`export`): hak OWNER entitas, bukan izin
 * (keputusan user 2026-12-10, §0.0f). Operator walau diberi izin apa
 * pun TIDAK bisa. Pemeriksaan slug `owner` di sini adalah pengecualian
 * sah terhadap "jangan periksa slug role": ia soal KEPEMILIKAN, kelas
 * yang sama dengan `EntityPolicy::delete()` — menghapus korespondensi
 * warga tidak bisa dibatalkan.
 */
class FormSubmissionPolicy
{
    public function viewAny(User $user, EntityForm $form): bool
    {
        return $user->hasEntityPermission($form->entity, 'entity.forms.submissions.view');
    }

    public function view(User $user, FormSubmission $submission): bool
    {
        return $user->hasEntityPermission($submission->entity, 'entity.forms.submissions.view');
    }

    public function delete(User $user, FormSubmission $submission): bool
    {
        return $user->entityMembershipFor($submission->entity)?->isRole('owner') ?? false;
    }

    public function deleteMany(User $user, EntityForm $form): bool
    {
        return $user->entityMembershipFor($form->entity)?->isRole('owner') ?? false;
    }

    /**
     * Ekspor CSV — hak OWNER, sama persis dengan hapus (keputusan user
     * 2026-12-17). Bukan izin: operator yang diberi semua izin formulir
     * tetap ditolak, begitu juga staf platform. Ekspor memindahkan data
     * pribadi warga keluar dari sistem ke berkas yang tak lagi
     * dilindungi gerbang apa pun, jadi kelasnya kepemilikan.
     */
    public function export(User $user, EntityForm $form): bool
    {
        return $user->entityMembershipFor($form->entity)?->isRole('owner') ?? false;
    }
}
