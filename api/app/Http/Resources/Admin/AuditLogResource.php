<?php

namespace App\Http\Resources\Admin;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * `audit_logs.subject_id` BUKAN morph Eloquent (lihat docblock
 * `AuditLog`) — tetap BIGINT internal, jadi TIDAK diterbitkan mentah
 * (docs/api-contract.md §3/§5). `subject_type` sudah string bebas yang
 * aman ditampilkan (nama tabel/konsep, bukan FQN class).
 *
 * @mixin AuditLog
 */
class AuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'actor' => $this->whenLoaded('actor', fn () => $this->actor?->name, fn () => null),
            // Super admin yang memakai akun `actor` lewat "masuk sebagai";
            // null untuk aksi yang dilakukan pemilik akun sendiri.
            'impersonator' => $this->whenLoaded('impersonator', fn () => $this->impersonator?->name, fn () => null),
            'actor_type' => $this->actor_type,
            'action' => $this->action,
            'subject_type' => $this->subject_type,
            'changes' => $this->changes,
            'created_at' => $this->created_at,
        ];
    }
}
