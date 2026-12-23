<?php

namespace App\Auth;

use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Support\Facades\Gate;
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
    /**
     * Super admin di balik sesi "masuk sebagai", kalau token membawa claim
     * `imp` yang lolos validasi. Lihat `impersonationIsValid()`.
     */
    private ?User $impersonator = null;

    public function user()
    {
        if ($this->user !== null) {
            return $this->user;
        }

        $user = parent::user();

        if ($user === null) {
            return null;
        }

        if (! $this->passwordVersionMatches($user) || ! $this->impersonationIsValid($user)) {
            $this->user = null;
            $this->impersonator = null;

            return null;
        }

        return $user;
    }

    /**
     * Penyamar sesi ini, atau null untuk sesi biasa. Memicu resolusi user
     * lebih dulu supaya claim `imp` tidak pernah dibaca tanpa divalidasi.
     */
    public function impersonator(): ?User
    {
        $this->user();

        return $this->user === null ? null : $this->impersonator;
    }

    /**
     * Parent membaca `sub` langsung dari payload tanpa memuat user, jadi
     * ia akan melewatkan pengecekan versi. Disalurkan lewat user().
     */
    public function getUserId()
    {
        return $this->user()?->getAuthIdentifier();
    }

    /**
     * Token "masuk sebagai" (claim `imp`) hanya hidup selama penyamarnya
     * MASIH boleh menyamar sebagai akun ini, diperiksa di setiap request
     * lewat `UserPolicy::impersonate()`, aturan yang sama dengan saat token
     * diterbitkan. Super admin yang diturunkan, dinonaktifkan, atau target
     * yang diangkat jadi staf: token yang sedang berjalan berhenti
     * diterima pada request berikutnya, tidak menunggu TTL habis.
     */
    private function impersonationIsValid(mixed $user): bool
    {
        $this->impersonator = null;

        $claim = $this->jwt->getPayload()->get(Impersonation::CLAIM);

        if ($claim === null) {
            return true;
        }

        if (! $user instanceof User || ! is_string($claim)) {
            return false;
        }

        $impersonator = User::where('ulid', $claim)->first();

        if ($impersonator === null || ! Gate::forUser($impersonator)->allows('impersonate', $user)) {
            return false;
        }

        $this->impersonator = $impersonator;

        return true;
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
