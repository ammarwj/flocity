<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ERD §2 — role entitas: `owner` dan `operator`. Tabel terpisah dari
 * PlatformRole meski bentuknya identik; jangan pernah di-join silang
 * dengan platform_roles.
 *
 * Keputusan user 2026-12-08: dua role saja, dan role entitas TIDAK
 * bernama "admin" — nama itu tertukar arti dengan admin platform.
 * Pembedaan wewenang antar pengelola pindah ke izin per-anggota
 * (`entity_member_permissions`), diberikan owner.
 */
class EntityRole extends Model
{
    use HasFactory;

    protected $fillable = ['slug', 'name', 'description', 'is_system'];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    public function entityMembers(): HasMany
    {
        return $this->hasMany(EntityMember::class, 'entity_role_id');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions', 'role_id', 'permission_id')
            ->wherePivot('role_scope', 'entity')
            ->withPivot('created_at');
    }

    /**
     * PENJAWAB TUNGGAL untuk "apakah role entitas ini punya permission X".
     * Dipanggil lewat EntityMember::hasPermission(), jangan query ulang
     * role_permissions di tempat lain.
     */
    public function hasPermission(string $slug): bool
    {
        return $this->permissions()->where('slug', $slug)->exists();
    }
}
