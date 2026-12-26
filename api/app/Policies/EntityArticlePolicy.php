<?php

namespace App\Policies;

use App\Models\Entity;
use App\Models\EntityArticle;
use App\Models\User;

/**
 * Artikel entitas (docs/phase4-progress.md §0.3, §0.4). Dua wewenang
 * SENGAJA terpisah, bukan satu "editor artikel":
 *
 * - `entity.articles.manage` → menulis & mengubah konten, termasuk
 *   draft. TIDAK boleh mengubah status.
 * - `entity.articles.publish` → HANYA mengubah status (terbit/batal
 *   terbit). TIDAK dengan sendirinya boleh mengubah konten.
 *
 * Pembagian ini dipakai ulang persis dari `PublicServicePolicy`
 * (Phase 3, `manage` vs `publish`) — penyusun dan penerbit adalah dua
 * wewenang, dan di sini penerbit menentukan apa yang dilihat
 * pengunjung anonim.
 *
 * NOL `before()` yang meloloskan staf platform (audit keamanan
 * 2026-12-11) — alasan lengkapnya di `EntityCatalogItemPolicy`.
 * Terbukti lewat HTTP sebelum perbaikan: super admin platform tanpa
 * keanggotaan membalas 201 saat MENULIS artikel atas nama entitas
 * orang lain dan 200 saat MENERBITKANNYA ke publik — artikel yang
 * `audit_logs` catat sebagai terbit oleh aktor platform, tetapi yang
 * dibaca pengunjung sebagai tulisan pemilik entitas. "Dua sumbu role
 * terpisah" (CLAUDE.md) tidak mengenal pengecualian untuk sumbu yang
 * lebih tinggi.
 */
class EntityArticlePolicy
{
    public function viewAny(User $user, Entity $entity): bool
    {
        // Daftar MENTAH (termasuk draft) untuk dashboard pengelola —
        // cukup keanggotaan, sama seperti EntityCatalogItemPolicy.
        // Daftar PUBLIK (hanya published) tidak lewat Policy sama
        // sekali, lihat PublicArticleController.
        return $user->entityMembershipFor($entity) !== null;
    }

    public function create(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.articles.manage');
    }

    public function updateLayout(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.articles.manage');
    }

    public function update(User $user, EntityArticle $article): bool
    {
        return $user->hasEntityPermission($article->entity, 'entity.articles.manage');
    }

    public function delete(User $user, EntityArticle $article): bool
    {
        return $user->hasEntityPermission($article->entity, 'entity.articles.manage');
    }

    public function publish(User $user, EntityArticle $article): bool
    {
        return $user->hasEntityPermission($article->entity, 'entity.articles.publish');
    }

    public function unpublish(User $user, EntityArticle $article): bool
    {
        return $user->hasEntityPermission($article->entity, 'entity.articles.publish');
    }
}
