<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ERD §3 `entity_locations` — 1:1 dengan Entity (UNIQUE entity_id) untuk
 * sekarang; denormalisasi disengaja empat level wilayah (lihat ERD §3).
 */
class EntityLocation extends Model
{
    use HasFactory;

    protected $fillable = [
        'entity_id', 'address', 'village_id', 'district_id', 'regency_id',
        'province_id', 'latitude', 'longitude', 'is_primary', 'maps_url',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_primary' => 'boolean',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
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
}
