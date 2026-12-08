<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ERD §7 `public_services` — TIDAK punya entity_id, dikelola langsung
 * admin platform (PRD §5.6). Tidak ada keanggotaan entitas untuk
 * disaring di sini; otorisasinya murni PublicServicePolicy (admin
 * platform).
 */
class PublicService extends Model
{
    use HasFactory, HasUlid;

    protected $fillable = [
        'category_id', 'name', 'description', 'phone', 'alt_phones', 'address',
        'village_id', 'district_id', 'regency_id', 'province_id',
        'latitude', 'longitude', 'operating_hours', 'source',
        'last_verified_at', 'verified_by', 'is_published',
    ];

    protected function casts(): array
    {
        return [
            'alt_phones' => 'array',
            'operating_hours' => 'array',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'last_verified_at' => 'datetime',
            'is_published' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PublicServiceCategory::class);
    }

    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function regency(): BelongsTo
    {
        return $this->belongsTo(Regency::class);
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Konteks publik — siapapun boleh panggil, tanpa gate role apa pun
     * (PRD §5.6: layanan publik gratis & tanpa login).
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /**
     * ERD §7: `source` dan `last_verified_at` wajib terisi sebelum
     * `is_published` boleh true. Dipanggil dari service/controller
     * sebelum menulis `is_published = true`, bukan constraint database.
     */
    public function isEligibleForPublishing(): bool
    {
        return filled($this->source) && $this->last_verified_at !== null;
    }
}
