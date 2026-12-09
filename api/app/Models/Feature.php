<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * ERD §5 `features`. `key` adalah satu-satunya hal yang kode kenal —
 * `FeatureResolver` (Tahap 2) membaca `key`, tidak pernah `name`.
 */
class Feature extends Model
{
    use HasFactory, HasUlid;

    protected $fillable = [
        'ulid',
        'key',
        'name',
        'type',
        'unit',
    ];

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class, 'plan_features')
            ->withPivot(['value', 'enabled']);
    }
}
