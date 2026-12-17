<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ERD §8 `advertisers`. Dikelola admin platform manual; nol kolom
 * penagihan (docs/phase4-progress.md §0.0b). `contact` adalah data
 * pribadi — hanya `Admin\AdvertiserResource` yang membacanya.
 */
class Advertiser extends Model
{
    use HasFactory, HasUlid;

    protected $fillable = ['name', 'contact', 'entity_id', 'is_active'];

    protected function casts(): array
    {
        return [
            'contact' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function advertisements(): HasMany
    {
        return $this->hasMany(Advertisement::class);
    }
}
