<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ERD §3 `entities`. TIDAK ADA global scope keanggotaan di sini secara
 * sengaja — lihat tiga konteks akses eksplisit di bawah, dan docblock
 * panjang sebelum method `accessibleBy()`.
 *
 * Route binding publik memakai `slug` (CITEXT), bukan `id` auto-increment
 * (CLAUDE.md "Slug, QR Code, dan URL publik").
 */
class Entity extends Model
{
    use HasFactory, HasUlid, SoftDeletes;

    protected $fillable = [
        'slug', 'name', 'primary_category_id', 'short_description',
        'status', 'published_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function primaryCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'primary_category_id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'entity_categories');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function entityMembers(): HasMany
    {
        return $this->hasMany(EntityMember::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'entity_members')
            ->withPivot(['entity_role_id', 'invited_by', 'accepted_at']);
    }

    public function entitySlugs(): HasMany
    {
        return $this->hasMany(EntitySlug::class);
    }

    public function entityDetail(): HasOne
    {
        return $this->hasOne(EntityDetail::class);
    }

    public function entityLinks(): HasMany
    {
        return $this->hasMany(EntityLink::class);
    }

    public function entityLocation(): HasOne
    {
        return $this->hasOne(EntityLocation::class);
    }

    public function entityMedia(): HasMany
    {
        return $this->hasMany(EntityMedia::class);
    }

    public function entityVerification(): HasOne
    {
        return $this->hasOne(EntityVerification::class);
    }

    /**
     * Konteks PUBLIK — siapapun boleh panggil, tidak menyaring
     * keanggotaan sama sekali. Dipakai direktori & profil publik.
     * Lihat CLAUDE.md "setiap akses ke data entitas tersaring
     * keanggotaan" — scope ini sengaja BUKAN jawaban untuk itu, ia
     * hanya menjawab "layak tampil ke pengunjung anonim".
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    /**
     * PENJAWAB TUNGGAL — konteks ANGGOTA: "entitas apa saja yang boleh
     * diakses user ini lewat entity_members". Dipakai di semua
     * controller dashboard entitas. JANGAN dipasang sebagai global
     * scope otomatis ke Entity:: — itu akan ikut menyaring query
     * direktori publik (anon wajib lihat semua entitas published) dan
     * query admin platform (admin wajib lihat semua entitas termasuk
     * non-published untuk moderasi).
     *
     * Konteks ADMIN PLATFORM tidak lewat method ini sama sekali — lihat
     * `EntityPolicy::before()` yang mengecek `platform_role_id` dulu
     * sebelum jatuh ke pengecekan keanggotaan.
     */
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        return $query->whereHas('entityMembers', function (Builder $q) use ($user): void {
            $q->where('user_id', $user->id);
        });
    }
}
