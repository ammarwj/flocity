<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\HasUlid;
use App\Support\PermissionResolver;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

#[Fillable(['name', 'email', 'password_hash'])]
#[Hidden(['password_hash', 'remember_token'])]
class User extends Authenticatable implements JWTSubject
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUlid, Notifiable;

    /**
     * Auth JWT bearer (CLAUDE.md "Stack"). Identifier publik (`ulid`)
     * dipakai sebagai subject, bukan `id` auto-increment — konsisten
     * dengan larangan membocorkan primary key di tempat yang terlihat
     * klien (PRD §9.2 aturan 3).
     */
    public function getJWTIdentifier(): string
    {
        return $this->getKey();
    }

    /**
     * @return array<string, mixed>
     */
    public function getJWTCustomClaims(): array
    {
        // Lihat App\Auth\VersionedJwtGuard: token yang claim ini tidak
        // sama dengan kolomnya ditolak, jadi ganti sandi mencabut semua
        // token lama.
        return ['pwv' => (int) $this->password_version];
    }

    /**
     * ERD §2: kolom password disimpan sebagai `password_hash`, bukan
     * `password` default Laravel.
     */
    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_hash' => 'hashed',
            'password_version' => 'integer',
            'must_change_password' => 'boolean',
        ];
    }

    public function platformRole(): BelongsTo
    {
        return $this->belongsTo(PlatformRole::class);
    }

    public function entityMembers(): HasMany
    {
        return $this->hasMany(EntityMember::class);
    }

    public function createdEntities(): HasMany
    {
        return $this->hasMany(Entity::class, 'created_by');
    }

    /**
     * `platform_role_id` NULL = user biasa (ERD §2). NULL berarti bukan
     * staf Flobamora sama sekali, apa pun slug yang ditanyakan.
     */
    public function hasPlatformRole(string $slug): bool
    {
        return $this->platformRole?->slug === $slug;
    }

    /**
     * Presedens deny > grant > role ada di PermissionResolver, bukan di
     * sini — supaya kedua sumbu memakai aturan yang sama persis.
     */
    public function hasPlatformPermission(string $slug): bool
    {
        return PermissionResolver::platform($this, $slug);
    }

    /**
     * Izin platform per-anggota, di atas izin role. Lihat
     * `user_platform_permissions`.
     */
    public function platformPermissionOverrides(): HasMany
    {
        return $this->hasMany(UserPlatformPermission::class);
    }

    public function isPlatformStaff(): bool
    {
        return $this->platform_role_id !== null;
    }

    /**
     * Konteks ANGGOTA — "entitas apa saja yang boleh diakses user ini
     * lewat keanggotaan". Pintasan tipis ke `Entity::accessibleBy()`,
     * yang adalah PENJAWAB TUNGGAL sesungguhnya (query builder-nya ada
     * di sana supaya bisa dirangkai dengan filter lain). Dipakai di
     * controller dashboard entitas untuk daftar/scope "entitas milik
     * saya". Lihat EntityPolicy::before() untuk override admin
     * platform, dan Entity::scopePublished() untuk konteks publik.
     */
    public function accessibleEntities(): Builder
    {
        return Entity::query()->accessibleBy($this);
    }

    /**
     * Role entitas user ini pada satu entitas tertentu, atau null kalau
     * bukan anggota. Dipakai Policy, bukan query manual di controller.
     *
     * **Undangan yang belum diterima bukan keanggotaan.** `accepted_at`
     * NULL berarti orang itu baru diundang dan belum menyetujui apa pun,
     * jadi ia bukan anggota — persis aturan yang sudah dinyatakan
     * `PermissionResolver::entityMember()`.
     *
     * Tanpa `whereNotNull` di sini, `EntityPolicy::view()` dan
     * `EntityMediaPolicy::viewAny()` memulangkan true untuk baris
     * pending, dan siapa pun yang diundang — atau yang sudah menolak —
     * membaca draft entitas yang sengaja belum dipublikasikan. Terbukti
     * lewat HTTP 2026-12-09: B yang tidak pernah mengklik apa pun
     * mendapat 200 berisi nama, deskripsi, dan status draft milik A.
     */
    public function entityMembershipFor(Entity $entity): ?EntityMember
    {
        return $this->entityMembers()
            ->where('entity_id', $entity->id)
            ->whereNotNull('accepted_at')
            ->with('entityRole')
            ->first();
    }

    public function hasEntityPermission(Entity $entity, string $slug): bool
    {
        return $this->entityMembershipFor($entity)?->hasPermission($slug) ?? false;
    }
}
