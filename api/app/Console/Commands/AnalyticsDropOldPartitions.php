<?php

namespace App\Console\Commands;

use App\Services\DailyAnalyticsAggregator;
use App\Support\ProfileEventPartitions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Retensi `profile_events` (docs/phase4-progress.md §0.0c): DROP partisi
 * yang SELURUH rentangnya lebih tua dari `analytics.retention_days`.
 * Satu-satunya jalur yang pernah menghapus data analitik — tidak ada
 * DELETE per baris, dan `daily_analytics` tidak pernah disentuh selain
 * ditulis.
 *
 * Urutan wajib, dan dijaga DI SINI (bukan hanya di jadwal):
 *  1. partisi ke depan dibuat DULU — command yang jalan sendirian tidak
 *     boleh membuat jendela tanpa partisi;
 *  2. agregat hari-hari di partisi itu dipastikan ada SEBELUM drop —
 *     scheduler agregasi yang mati lama tidak boleh membuat riwayat
 *     hilang dua kali (kejadian dan agregatnya);
 *  3. baru DROP, dalam satu transaksi per partisi.
 */
class AnalyticsDropOldPartitions extends Command
{
    protected $signature = 'analytics:drop-old-partitions';

    protected $description = 'Drop partisi profile_events yang seluruhnya lebih tua dari masa retensi';

    public function handle(DailyAnalyticsAggregator $aggregator): int
    {
        ProfileEventPartitions::ensureWindow();

        $dropped = 0;

        foreach (ProfileEventPartitions::expired() as $partition) {
            DB::transaction(function () use ($aggregator, $partition): void {
                $aggregator->aggregateSpan($partition['from'], $partition['to']);
                ProfileEventPartitions::drop($partition['name']);
            });

            $this->line("Dibuang: {$partition['name']}");
            $dropped++;
        }

        $this->info("Partisi dibuang: {$dropped}.");

        return self::SUCCESS;
    }
}
