<?php

namespace App\Policies;

use App\Models\Advertisement;
use App\Models\User;

/**
 * Iklan tidak punya pemilik entitas — murni gate platform
 * (`platform.staff` di route + permission di sini). TIDAK ADA
 * `before()`: pola itu sudah empat kali jadi lubang di project ini
 * (EntityMediaPolicy, EntityCatalogItemPolicy, EntityArticlePolicy,
 * EntityMemberPolicy). Wewenang dari permission lewat
 * `PermissionResolver`, tidak pernah dari slug role. Super admin lolos
 * karena role-nya MEMILIKI permission itu di `role_permissions`,
 * bukan karena pengecualian di sini.
 *
 * `ads.manage` menyusun data; `ads.publish` menentukan apa yang dilihat
 * seluruh pengunjung. Role identik, izin berbeda, hasil berbeda.
 */
class AdvertisementPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->manage($user) || $this->publish($user);
    }

    public function view(User $user, Advertisement $ad): bool
    {
        return $this->manage($user) || $this->publish($user);
    }

    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    public function update(User $user, Advertisement $ad): bool
    {
        return $this->manage($user);
    }

    public function delete(User $user, Advertisement $ad): bool
    {
        return $this->manage($user);
    }

    public function stats(User $user, Advertisement $ad): bool
    {
        return $this->manage($user);
    }

    public function publish(User $user, ?Advertisement $ad = null): bool
    {
        return $user->hasPlatformPermission('ads.publish');
    }

    public function pause(User $user, Advertisement $ad): bool
    {
        return $user->hasPlatformPermission('ads.publish');
    }

    private function manage(User $user): bool
    {
        return $user->hasPlatformPermission('ads.manage');
    }
}
