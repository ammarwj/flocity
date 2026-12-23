<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk user yang boleh dilihat klien lewat endpoint auth. Primary key
 * auto-increment TIDAK pernah ikut (CLAUDE.md "Slug, QR Code, dan URL
 * publik" — identifier publik adalah `ulid`). `is_platform_staff` adalah
 * flag turunan, bukan `platform_role_id` mentah, supaya frontend tidak
 * menyusun ulang aturan "siapa staf" sendiri.
 *
 * @mixin User
 */
class AuthUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified' => $this->email_verified_at !== null,
            'status' => $this->status,
            'is_platform_staff' => $this->isPlatformStaff(),
            // Akun hasil undangan yang masih memakai kata sandi awal. Web
            // membawa pengguna ini ke "buat kata sandi baru" sebelum apa pun.
            'must_change_password' => (bool) $this->must_change_password,
        ];
    }
}
