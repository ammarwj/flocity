<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use App\Support\PermissionResolver;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ERD §2 `entity_members` — jawaban "One Account - Multiple Entities"
 * (PRD §3.3) dan kebalikannya. Setiap query data entitas yang perlu tahu
 * "apakah user ini anggota entitas X dan dengan role apa" lewat tabel
 * ini, bukan `where('user_id', ...)` manual di controller.
 *
 * `ulid` ditambahkan migration 000071 (kontrak API §6 — endpoint member
 * mengembalikan dan menerima `memberUlid`, bukan PK auto-increment).
 */
#[Hidden(['invitation_token_hash'])]
class EntityMember extends Model
{
    use HasFactory, HasUlid;

    protected $fillable = ['entity_id', 'user_id', 'entity_role_id', 'invited_by', 'accepted_at'];

    protected function casts(): array
    {
        return [
            'accepted_at' => 'datetime',
            'invitation_expires_at' => 'datetime',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function entityRole(): BelongsTo
    {
        return $this->belongsTo(EntityRole::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /**
     * Izin per-anggota, di atas izin role. Lihat
     * `entity_member_permissions`.
     */
    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(EntityMemberPermission::class);
    }

    /**
     * PENJAWAB TUNGGAL untuk "apakah keanggotaan ini punya permission X
     * di entitasnya". Dipanggil dari Policy, bukan dihitung ulang di
     * controller.
     *
     * Presedens deny > grant > role ada di PermissionResolver, bukan di
     * sini — supaya kedua sumbu memakai aturan yang sama persis.
     */
    public function hasPermission(string $slug): bool
    {
        return PermissionResolver::entityMember($this, $slug);
    }

    public function isRole(string $slug): bool
    {
        return $this->entityRole?->slug === $slug;
    }
}
