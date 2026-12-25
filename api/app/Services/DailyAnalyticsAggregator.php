<?php

namespace App\Services;

use App\Support\DisplayTime;
use App\Support\ProfileEventPartitions;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * PENULIS TUNGGAL `daily_analytics` (Phase 4 Tahap 6). Upsert dari
 * `profile_events` — idempotent: menjalankan dua kali untuk tanggal yang
 * sama menghasilkan angka yang sama, bukan berlipat.
 *
 * Batas "hari" mengikuti `analytics.timezone` (default `app.display_timezone`).
 *
 * Satu hari TIDAK dihitung ulang kalau awalnya sudah lebih tua dari
 * partisi tertua yang masih ada: sebagian kejadiannya sudah di-drop,
 * dan upsert dari sisa yang tersisa akan MENIMPA agregat yang benar
 * dengan angka yang lebih kecil — satu-satunya jejak yang sengaja
 * disimpan selamanya.
 *
 * `unique_visitors` = `COUNT(DISTINCT visitor_hash)` pada kejadian
 * `view` dalam hari itu: unik PER HARI (§0.6c).
 */
class DailyAnalyticsAggregator
{
    public static function timezone(): string
    {
        return (string) (config('analytics.timezone') ?: DisplayTime::timezone());
    }

    /** Hari (di zona analitik) tempat $moment jatuh. */
    public static function dayOf(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone(self::timezone())->startOfDay();
    }

    /**
     * Agregasi satu hari. Mengembalikan jumlah baris (entitas) yang di-upsert;
     * 0 juga berarti hari itu dilewati karena datanya sudah di luar retensi.
     */
    public function aggregateDay(CarbonInterface $day): int
    {
        $start = CarbonImmutable::parse($day->format('Y-m-d'), self::timezone())->startOfDay();
        $end = $start->addDay();

        $earliest = ProfileEventPartitions::earliestFrom();

        if ($earliest === null || $start->utc() < $earliest) {
            return 0;
        }

        return DB::affectingStatement(<<<'SQL'
            INSERT INTO daily_analytics (
                entity_id, date, views, unique_visitors, whatsapp_clicks, phone_clicks,
                location_clicks, catalog_clicks, article_clicks, form_submits, qr_downloads,
                created_at, updated_at
            )
            SELECT entity_id, ?::date,
                COUNT(*) FILTER (WHERE type = 'view'),
                COUNT(DISTINCT visitor_hash) FILTER (WHERE type = 'view'),
                COUNT(*) FILTER (WHERE type = 'whatsapp'),
                COUNT(*) FILTER (WHERE type = 'phone'),
                COUNT(*) FILTER (WHERE type = 'location'),
                COUNT(*) FILTER (WHERE type = 'catalog'),
                COUNT(*) FILTER (WHERE type = 'article'),
                COUNT(*) FILTER (WHERE type = 'form'),
                COUNT(*) FILTER (WHERE type = 'qr_download'),
                now(), now()
            FROM profile_events
            WHERE occurred_at >= ? AND occurred_at < ?
            GROUP BY entity_id
            ON CONFLICT (entity_id, date) DO UPDATE SET
                views = EXCLUDED.views,
                unique_visitors = EXCLUDED.unique_visitors,
                whatsapp_clicks = EXCLUDED.whatsapp_clicks,
                phone_clicks = EXCLUDED.phone_clicks,
                location_clicks = EXCLUDED.location_clicks,
                catalog_clicks = EXCLUDED.catalog_clicks,
                article_clicks = EXCLUDED.article_clicks,
                form_submits = EXCLUDED.form_submits,
                qr_downloads = EXCLUDED.qr_downloads,
                updated_at = now()
            SQL, [
            $start->format('Y-m-d'),
            $start->utc()->format('Y-m-d H:i:sP'),
            $end->utc()->format('Y-m-d H:i:sP'),
        ]);
    }

    /** Semua hari yang menyentuh [$from, $to) — dipakai sebelum drop partisi. */
    public function aggregateSpan(CarbonInterface $from, CarbonInterface $to): int
    {
        $day = self::dayOf($from);
        $last = self::dayOf(CarbonImmutable::instance($to)->subSecond());
        $rows = 0;

        while ($day <= $last) {
            $rows += $this->aggregateDay($day);
            $day = $day->addDay();
        }

        return $rows;
    }
}
