<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ERD §4 — wilayah hierarkis, tanpa deleted_at (pemekaran diurus
 * seeder). Tidak ada ulid: wilayah tidak muncul sendiri di URL publik,
 * selalu lewat entity/public_service.
 */
class Province extends Model
{
    protected $fillable = ['code', 'name'];

    public function regencies(): HasMany
    {
        return $this->hasMany(Regency::class);
    }
}
