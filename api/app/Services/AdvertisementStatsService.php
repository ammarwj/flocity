<?php

namespace App\Services;

use App\Models\Advertisement;
use App\Support\DisplayTime;
use Illuminate\Support\Facades\DB;

/**
 * PENULIS TUNGGAL `advertisement_stats`. Atomik di database
 * (`INSERT ... ON CONFLICT DO UPDATE SET x = x + 1`), tidak pernah
 * baca-lalu-tulis: dua klik bersamaan harus menjadi dua, bukan satu
 * (audit Phase 2 menemukan baca-tanpa-lock menghitung salah).
 */
class AdvertisementStatsService
{
    public function recordImpression(Advertisement $ad): void
    {
        $this->bump($ad, 'impressions');
    }

    public function recordClick(Advertisement $ad): void
    {
        $this->bump($ad, 'clicks');
    }

    private function bump(Advertisement $ad, string $column): void
    {
        // `$column` hanya dua nilai literal dari dua pemanggil di atas.
        DB::statement(
            "INSERT INTO advertisement_stats (advertisement_id, date, {$column}) VALUES (?, ?, 1) ".
            "ON CONFLICT (advertisement_id, date) DO UPDATE SET {$column} = advertisement_stats.{$column} + 1",
            [$ad->id, DisplayTime::today()->toDateString()],
        );
    }
}
