<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * ERD §5 `plans`. Admin mengelola paket, harga, fitur lewat dashboard
 * (Tahap 3) — kode membaca `is_default`, tidak pernah `slug`/`name`
 * (CLAUDE.md invarian "tidak ada nama paket di dalam kode").
 *
 * Route binding publik via `ulid`, bukan PK auto-increment —
 * `HasUlid` mengisi kolomnya sendiri saat dibuat.
 */
class Plan extends Model
{
    use HasFactory, HasUlid;

    protected $fillable = [
        'ulid',
        'slug',
        'name',
        'description',
        'price_monthly',
        'price_yearly',
        'is_active',
        'is_default',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'integer',
            'price_yearly' => 'integer',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function features(): BelongsToMany
    {
        return $this->belongsToMany(Feature::class, 'plan_features')
            ->withPivot(['value', 'enabled']);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }
}
