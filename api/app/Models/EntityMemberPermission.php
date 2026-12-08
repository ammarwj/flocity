<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Izin entitas per-anggota (keputusan user 2026-12-08). Inilah jawaban
 * frasa "sesuai izin" di PRD §3.2: owner memberi operator wewenang satu
 * per satu — kelola profil saja, kelola konten saja, atau penuh.
 *
 * Menunjuk `entity_members`, bukan (user, entity): izin ikut mati bersama
 * keanggotaannya, jadi mengeluarkan lalu memasukkan ulang seseorang tidak
 * menghidupkan wewenang lamanya.
 *
 * Dibaca HANYA lewat PermissionResolver::entityMember().
 */
class EntityMemberPermission extends Model
{
    protected $fillable = ['entity_member_id', 'permission_id', 'effect', 'granted_by', 'reason'];

    public function entityMember(): BelongsTo
    {
        return $this->belongsTo(EntityMember::class);
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
