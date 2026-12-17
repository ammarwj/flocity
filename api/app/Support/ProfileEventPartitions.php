<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * PENJAWAB TUNGGAL untuk partisi `profile_events`: namanya, batasnya,
 * pembuatan ke depan, dan kapan sebuah partisi boleh di-drop
 * (docs/phase4-progress.md §0.0c, §0.6a).
 *
 * Batas partisi selalu bulan kalender UTC. Retensi dan jendela ke depan
 * dibaca dari `config/analytics.php`, tidak ditulis di tempat lain.
 *
 * Satu-satunya jalur yang menghapus data analitik adalah DROP partisi
 * di sini; tidak ada DELETE per baris (mengunci tabel).
 */
class ProfileEventPartitions
{
    public const TABLE = 'profile_events';

    public static function nameFor(CarbonInterface $month): string
    {
        $m = CarbonImmutable::instance($month)->utc();

        return sprintf('%s_y%04dm%02d', self::TABLE, $m->year, $m->month);
    }

    /**
     * Buat partisi bulan dari $month kalau belum ada. Idempotent.
     * Mengembalikan true kalau baru dibuat.
     */
    public static function ensureMonth(CarbonInterface $month): bool
    {
        $from = CarbonImmutable::instance($month)->utc()->startOfMonth();
        $to = $from->addMonth();
        $name = self::nameFor($from);

        $existed = self::exists($name);

        DB::statement(sprintf(
            "CREATE TABLE IF NOT EXISTS %s PARTITION OF %s FOR VALUES FROM ('%s') TO ('%s')",
            '"'.$name.'"',
            self::TABLE,
            $from->format('Y-m-d H:i:sP'),
            $to->format('Y-m-d H:i:sP'),
        ));

        return ! $existed;
    }

    /**
     * Bulan berjalan sampai `partitions_ahead` bulan ke depan.
     * Mengembalikan jumlah partisi yang baru dibuat.
     */
    public static function ensureWindow(): int
    {
        $ahead = max(0, (int) config('analytics.partitions_ahead', 2));
        $start = CarbonImmutable::now('UTC')->startOfMonth();
        $created = 0;

        for ($i = 0; $i <= $ahead; $i++) {
            if (self::ensureMonth($start->addMonths($i))) {
                $created++;
            }
        }

        return $created;
    }

    /**
     * @return list<array{name: string, from: CarbonImmutable, to: CarbonImmutable}> terurut dari yang tertua
     */
    public static function all(): array
    {
        $rows = DB::select(<<<'SQL'
            SELECT c.relname AS name,
                   (regexp_match(pg_get_expr(c.relpartbound, c.oid), 'FROM \(''([^'']+)''\) TO \(''([^'']+)''\)'))[1] AS from_ts,
                   (regexp_match(pg_get_expr(c.relpartbound, c.oid), 'FROM \(''([^'']+)''\) TO \(''([^'']+)''\)'))[2] AS to_ts
            FROM pg_inherits i
            JOIN pg_class c ON c.oid = i.inhrelid
            JOIN pg_class p ON p.oid = i.inhparent
            WHERE p.relname = ?
            SQL, [self::TABLE]);

        $partitions = [];
        foreach ($rows as $row) {
            if ($row->from_ts === null || $row->to_ts === null) {
                continue; // partisi DEFAULT — tidak dibuat project ini
            }
            $partitions[] = [
                'name' => $row->name,
                'from' => CarbonImmutable::parse($row->from_ts)->utc(),
                'to' => CarbonImmutable::parse($row->to_ts)->utc(),
            ];
        }

        usort($partitions, fn ($a, $b) => $a['from'] <=> $b['from']);

        return $partitions;
    }

    /**
     * Partisi yang SELURUH rentangnya (batas atas eksklusif) sudah lewat
     * dari `now() - retention_days`. Partisi yang sebagian masih di
     * dalam jendela TIDAK termasuk.
     *
     * @return list<array{name: string, from: CarbonImmutable, to: CarbonImmutable}>
     */
    public static function expired(): array
    {
        $cutoff = CarbonImmutable::now('UTC')->subDays(max(1, (int) config('analytics.retention_days', 90)));

        return array_values(array_filter(
            self::all(),
            fn (array $p) => $p['to'] <= $cutoff,
        ));
    }

    /** Batas bawah partisi tertua yang masih ada — data sebelum ini sudah tidak ada. */
    public static function earliestFrom(): ?CarbonImmutable
    {
        return self::all()[0]['from'] ?? null;
    }

    public static function drop(string $name): void
    {
        // Nama berasal dari catalog pg_class milik partisi tabel ini, bukan
        // dari input; tetap di-quote.
        DB::statement('DROP TABLE IF EXISTS "'.str_replace('"', '', $name).'"');
    }

    private static function exists(string $name): bool
    {
        return DB::selectOne('SELECT to_regclass(?) AS r', [$name])->r !== null;
    }
}
