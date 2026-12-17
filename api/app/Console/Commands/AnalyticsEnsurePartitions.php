<?php

namespace App\Console\Commands;

use App\Support\ProfileEventPartitions;
use Illuminate\Console\Command;

/**
 * Membuat partisi `profile_events` bulan berjalan sampai
 * `analytics.partitions_ahead` bulan ke depan. Idempotent.
 *
 * Kegagalannya terjadi tengah malam tanggal 1, tanpa deploy apa pun:
 * INSERT pertama bulan baru ditolak karena tidak ada partisinya
 * (docs/phase4-progress.md §0.6a). Karena itu dijalankan scheduler
 * harian dan SELALU sebelum `analytics:drop-old-partitions`.
 */
class AnalyticsEnsurePartitions extends Command
{
    protected $signature = 'analytics:ensure-partitions';

    protected $description = 'Buat partisi profile_events untuk bulan ini dan bulan-bulan ke depan';

    public function handle(): int
    {
        $created = ProfileEventPartitions::ensureWindow();

        $this->info("Partisi baru dibuat: {$created}.");

        return self::SUCCESS;
    }
}
