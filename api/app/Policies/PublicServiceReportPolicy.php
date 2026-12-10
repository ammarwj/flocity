<?php

namespace App\Policies;

use App\Models\PublicServiceReport;
use App\Models\User;

/**
 * docs/phase3-progress.md Tahap 6 — menindak laporan adalah bagian
 * pekerjaan mengelola data layanan, BUKAN menerbitkan apa pun. Permission
 * `public_services.manage` (BUKAN permission baru, BUKAN `publish`) —
 * sama permission dengan `PublicServicePolicy::update()`/`verify()`.
 */
class PublicServiceReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPlatformPermission('public_services.manage');
    }

    public function view(User $user, PublicServiceReport $report): bool
    {
        return $user->hasPlatformPermission('public_services.manage');
    }

    public function handle(User $user, PublicServiceReport $report): bool
    {
        return $user->hasPlatformPermission('public_services.manage');
    }
}
