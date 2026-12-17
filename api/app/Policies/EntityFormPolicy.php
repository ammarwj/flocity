<?php

namespace App\Policies;

use App\Models\Entity;
use App\Models\EntityForm;
use App\Models\User;

/**
 * Perancang formulir — gate wewenang SATU-SATUNYA `entity.forms.manage`
 * (docs/phase4-progress.md §0.3). Merancang formulir TIDAK memberi hak
 * membaca kirimannya (`entity.forms.submissions.view`, lihat
 * `FormSubmissionPolicy`) — dua wewenang, dua gate.
 *
 * NOL `before()` yang meloloskan staf platform — pola yang sama dengan
 * empat policy yang sudah ditutup (Media, Katalog, Artikel, Member).
 */
class EntityFormPolicy
{
    public function viewAny(User $user, Entity $entity): bool
    {
        // Daftar formulir (nama, susunan) untuk dashboard: cukup
        // keanggotaan. Hitungan kiriman TIDAK ikut kecuali pembacanya
        // punya `submissions.view` (lihat EntityFormResource).
        return $user->entityMembershipFor($entity) !== null;
    }

    public function create(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.forms.manage');
    }

    public function update(User $user, EntityForm $form): bool
    {
        return $user->hasEntityPermission($form->entity, 'entity.forms.manage');
    }

    public function delete(User $user, EntityForm $form): bool
    {
        return $user->hasEntityPermission($form->entity, 'entity.forms.manage');
    }
}
