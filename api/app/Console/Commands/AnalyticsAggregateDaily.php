<?php

namespace App\Console\Commands;

use App\Services\DailyAnalyticsAggregator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Mengisi `daily_analytics` dari `profile_events`. Tanpa `--date`:
 * kemarin dan hari ini (hari ini masih berjalan — dihitung ulang tiap
 * run). Idempotent: upsert, bukan penambahan.
 */
class AnalyticsAggregateDaily extends Command
{
    protected $signature = 'analytics:aggregate-daily {--date= : Tanggal Y-m-d (zona analitik); kosong = kemarin dan hari ini}';

    protected $description = 'Agregasi kejadian profil ke daily_analytics (idempotent)';

    public function handle(DailyAnalyticsAggregator $aggregator): int
    {
        $option = $this->option('date');

        if ($option !== null) {
            if (! is_string($option) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $option)
                || CarbonImmutable::createFromFormat('Y-m-d', $option) === false) {
                $this->error('Format --date harus Y-m-d.');

                return self::INVALID;
            }

            $days = [CarbonImmutable::createFromFormat('Y-m-d', $option, DailyAnalyticsAggregator::timezone())];
        } else {
            $today = DailyAnalyticsAggregator::dayOf(CarbonImmutable::now());
            $days = [$today->subDay(), $today];
        }

        $rows = 0;
        foreach ($days as $day) {
            $rows += $aggregator->aggregateDay($day);
        }

        $this->info("Baris agregat ditulis: {$rows}.");

        return self::SUCCESS;
    }
}
