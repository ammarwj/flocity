<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Agregat harian iklan. TIDAK punya `$fillable` dan tidak pernah
 * ditulis lewat Eloquent: satu-satunya penulis
 * `AdvertisementStatsService` (upsert atomik). Model ini hanya untuk dibaca.
 */
class AdvertisementStat extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'impressions' => 'integer',
            'clicks' => 'integer',
        ];
    }
}
