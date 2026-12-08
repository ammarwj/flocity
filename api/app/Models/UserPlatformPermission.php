<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Izin platform per-anggota (keputusan user 2026-12-08). Super admin
 * memberi dan mencabut wewenang admin satu per satu lewat tabel ini;
 * "admin konten" dan "admin verifikasi" adalah role `admin` yang sama
 * dengan baris berbeda di sini.
 *
 * Dibaca HANYA lewat PermissionResolver::platform(). Jangan query tabel
 * ini dari controller atau policy — presedens deny > grant > role hanya
 * benar kalau satu tempat yang menjawabnya.
 */
class UserPlatformPermission extends Model
{
    protected $fillable = ['user_id', 'permission_id', 'effect', 'granted_by', 'reason'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }

    /**
     * Aktor yang memberi/mencabut. §11.2 mewajibkan perubahan role
     * tercatat beserta aktornya; log tanpa aktor tidak berguna saat
     * insiden.
     */
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
