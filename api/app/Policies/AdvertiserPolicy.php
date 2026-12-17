<?php

namespace App\Policies;

use App\Models\Advertiser;
use App\Models\User;

/**
 * Pengiklan memuat `contact` (data pribadi) — hanya `ads.manage`.
 * Penerbit (`ads.publish`) cukup melihat NAMA pengiklan di iklan, dan
 * itu datang dari resource iklan, bukan dari endpoint ini. Tanpa
 * `before()` (lihat `AdvertisementPolicy`).
 */
class AdvertiserPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->manage($user);
    }

    public function view(User $user, Advertiser $advertiser): bool
    {
        return $this->manage($user);
    }

    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    public function update(User $user, Advertiser $advertiser): bool
    {
        return $this->manage($user);
    }

    public function delete(User $user, Advertiser $advertiser): bool
    {
        return $this->manage($user);
    }

    private function manage(User $user): bool
    {
        return $user->hasPlatformPermission('ads.manage');
    }
}
