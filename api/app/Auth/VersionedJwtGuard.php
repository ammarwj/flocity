<?php

namespace App\Auth;

use App\Models\User;
use PHPOpenSourceSaver\JWTAuth\JWTGuard;

/**
 * Guard `api` = JWTGuard bawaan + satu syarat: claim `pwv` di token
 * wajib sama dengan `users.password_version`. Begitu kata sandi
 * berubah, versi naik dan setiap token yang diterbitkan sebelumnya
 * (perangkat lain, tab lain, token curian) berhenti diterima.
 *
 * Dipasang di guard, bukan middleware, supaya ia berlaku di semua
 * jalur yang membaca user dari token: `auth:api`, `Auth::guard('api')
 * ->user()` di route publik yang membaca token opsional, dan
 * `/auth/refresh` (yang diproteksi `auth:api`, jadi token lama tidak
 * bisa ditukar dengan token baru).
 *
 * Claim yang hilang dibaca sebagai 0: token yang terbit sebelum kolom
 * ini ada tetap hidup sampai user mengganti sandinya.
 */
class VersionedJwtGuard extends JWTGuard
{
    public function user()
    {
        if ($this->user !== null) {
            return $this->user;
        }

        $user = parent::user();

        if ($user === null) {
            return null;
        }

        if (! $this->passwordVersionMatches($user)) {
            $this->user = null;

            return null;
        }

        return $user;
    }

    /**
     * Parent membaca `sub` langsung dari payload tanpa memuat user, jadi
     * ia akan melewatkan pengecekan versi. Disalurkan lewat user().
     */
    public function getUserId()
    {
        return $this->user()?->getAuthIdentifier();
    }

    private function passwordVersionMatches(mixed $user): bool
    {
        if (! $user instanceof User) {
            return true;
        }

        $claim = $this->jwt->getPayload()->get('pwv');

        return (int) ($claim ?? 0) === (int) $user->password_version;
    }
}
