<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Agregat harian per entitas (Phase 4 Tahap 6). Hanya DIBACA lewat
 * model ini; satu-satunya penulis adalah `DailyAnalyticsAggregator`
 * (upsert SQL), makanya `$guarded = ['*']`.
 */
class DailyAnalytic extends Model
{
    protected $table = 'daily_analytics';

    protected $guarded = ['*'];

    protected $hidden = ['id', 'entity_id'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }
}
