<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ERD §2 — role platform (super_admin, admin, content_operator,
 * verification_officer). Tabel terpisah dari EntityRole meski bentuknya
 * identik; jangan pernah di-join silang dengan entity_roles.
 */
class PlatformRole extends Model
{
    use HasFactory;

    protected $fillable = ['slug', 'name', 'description', 'is_system'];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'platform_role_id');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions', 'role_id', 'permission_id')
            ->wherePivot('role_scope', 'platform')
            ->withPivot('created_at');
    }

    /**
     * PENJAWAB TUNGGAL untuk "apakah role platform ini punya permission X".
     * Dipanggil lewat User::hasPlatformPermission(), jangan query ulang
     * role_permissions di tempat lain.
     */
    public function hasPermission(string $slug): bool
    {
        return $this->permissions()->where('slug', $slug)->exists();
    }
}
