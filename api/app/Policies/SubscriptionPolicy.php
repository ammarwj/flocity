<?php

namespace App\Policies;

use App\Models\Entity;
use App\Models\User;

/**
 * Gate langganan & checkout entitas (docs/phase2-progress.md Tahap 4).
 * Sumbu ENTITAS: `entity.subscription.manage`, diberikan owner ke
 * operator lewat `entity_member_permissions` kalau owner mau. TIDAK
 * PERNAH memeriksa slug role (CLAUDE.md "wewenang datang dari izin
 * per-anggota, bukan dari nama role").
 *
 * TANPA `before()` yang meloloskan staf platform — berbeda dari
 * `EntityMediaPolicy`/`EntityPolicy` yang memilikinya, dan perbedaan itu
 * disengaja. `entities.manage` adalah wewenang MODERASI (menonaktifkan
 * profil, mengubah status publikasi); ia bukan wewenang membelanjakan
 * uang orang lain. Admin platform yang bisa menekan "Bayar" atas nama
 * entitas menciptakan tagihan di invoice milik pemilik warung tanpa
 * pemilik warung pernah menyetujuinya, dan audit log-nya akan menyebut
 * admin sebagai aktor sementara yang ditagih orang lain.
 *
 * Konsekuensinya: tidak ada jalan bagi dukungan untuk "membantu
 * checkout". Itu memang pilihan — kalau nanti dibutuhkan, ia perlu
 * permission SENDIRI (`payments.manage` atau serupa) dan prosedurnya
 * ditulis lebih dulu, bukan diloloskan diam-diam lewat `before()` di
 * sini.
 */
class SubscriptionPolicy
{
    public function subscribe(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.subscription.manage');
    }
}
