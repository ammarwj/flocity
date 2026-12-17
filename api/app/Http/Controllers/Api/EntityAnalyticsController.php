<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FeatureLimitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\ShowAnalyticsRequest;
use App\Models\DailyAnalytic;
use App\Models\Entity;
use App\Services\DailyAnalyticsAggregator;
use App\Support\FeatureResolver;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * GET /api/entities/{ulid}/analytics?from=&to= — statistik entitas
 * untuk pengelola berizin (Phase 4 Tahap 6, docs/phase4-progress.md
 * §0.0c). Membaca `daily_analytics` SAJA; `profile_events` tidak punya
 * pembaca di mana pun, dan `visitor_hash`/`referrer` tidak pernah
 * keluar dari API.
 *
 * Tiga gerbang, tiga jawaban:
 *  - izin `entity.analytics.view`          → `DailyAnalyticPolicy` (403 polos)
 *  - `basic_analytics` tidak dicakup paket → 403 + feature
 *  - `from` lebih lama dari `analytics_history_days` → 403 + feature + limit
 * `advanced_analytics` TIDAK menolak: tanpa fitur itu rincian per jenis
 * kejadian tidak ada di response (key `breakdown` dan kolom per jenis
 * di `series` tidak dikirim), bukan dikirim lalu disembunyikan klien.
 */
class EntityAnalyticsController extends Controller
{
    private const DEFAULT_WINDOW_DAYS = 30;

    /** key kejadian → [kolom daily_analytics, label untuk pemilik] */
    private const BREAKDOWN = [
        'whatsapp' => ['whatsapp_clicks', 'Klik WhatsApp'],
        'phone' => ['phone_clicks', 'Klik telepon'],
        'location' => ['location_clicks', 'Klik lokasi'],
        'catalog' => ['catalog_clicks', 'Klik katalog'],
        'article' => ['article_clicks', 'Klik artikel'],
        'form' => ['form_submits', 'Kiriman formulir'],
        // Bukan "dipindai": jumlah pemindaian tidak kita ketahui.
        'qr_download' => ['qr_downloads', 'QR diunduh'],
    ];

    public function show(ShowAnalyticsRequest $request, string $ulid): JsonResponse
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('viewAny', [DailyAnalytic::class, $entity]);

        if (! FeatureResolver::enabled($entity, 'basic_analytics')) {
            throw new FeatureLimitException(
                'Paket Anda tidak mencakup statistik kunjungan. Tingkatkan paket untuk melihatnya.',
                'basic_analytics',
                0,
            );
        }

        $historyDays = FeatureResolver::limit($entity, 'analytics_history_days');

        if ($historyDays < 1) {
            throw new FeatureLimitException(
                'Paket Anda belum mencakup riwayat statistik. Tingkatkan paket untuk melihatnya.',
                'analytics_history_days',
                $historyDays,
            );
        }

        $today = DailyAnalyticsAggregator::dayOf(CarbonImmutable::now());
        $earliest = $today->subDays($historyDays - 1);

        $to = $request->validated('to') !== null
            ? CarbonImmutable::createFromFormat('Y-m-d', $request->validated('to'), DailyAnalyticsAggregator::timezone())->startOfDay()
            : $today;

        if ($to > $today) {
            throw ValidationException::withMessages(['to' => ['Tanggal akhir tidak boleh di masa depan.']]);
        }

        $from = $request->validated('from') !== null
            ? CarbonImmutable::createFromFormat('Y-m-d', $request->validated('from'), DailyAnalyticsAggregator::timezone())->startOfDay()
            : $to->subDays(min(self::DEFAULT_WINDOW_DAYS, $historyDays) - 1);

        if ($from < $earliest) {
            throw new FeatureLimitException(
                "Paket Anda mencakup riwayat statistik {$historyDays} hari terakhir. Tingkatkan paket untuk melihat periode yang lebih lama.",
                'analytics_history_days',
                $historyDays,
            );
        }

        $hasBreakdown = FeatureResolver::enabled($entity, 'advanced_analytics');

        $rows = DailyAnalytic::where('entity_id', $entity->id)
            ->whereBetween('date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->get()
            ->keyBy(fn (DailyAnalytic $row) => $row->date->format('Y-m-d'));

        $series = [];
        $views = 0;
        $uniqueDaily = 0;
        $totals = array_fill_keys(array_keys(self::BREAKDOWN), 0);

        for ($day = $from; $day <= $to; $day = $day->addDay()) {
            $row = $rows->get($day->format('Y-m-d'));

            $point = [
                'date' => $day->format('Y-m-d'),
                'views' => (int) ($row?->views ?? 0),
                'unique_visitors' => (int) ($row?->unique_visitors ?? 0),
            ];

            $views += $point['views'];
            $uniqueDaily += $point['unique_visitors'];

            if ($hasBreakdown) {
                foreach (self::BREAKDOWN as $key => [$column]) {
                    $point[$key] = (int) ($row?->{$column} ?? 0);
                    $totals[$key] += $point[$key];
                }
            }

            $series[] = $point;
        }

        $data = [
            'period' => [
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
                'days' => count($series),
                'history_days' => $historyDays,
                'timezone' => DailyAnalyticsAggregator::timezone(),
            ],
            'summary' => [
                'views' => $views,
                // Jumlah pengunjung unik PER HARI — bukan orang unik lintas
                // hari (hari berbeda = pengunjung berbeda, sengaja).
                'unique_visitors_daily_total' => $uniqueDaily,
            ],
            'series' => $series,
            'capabilities' => [
                'has_breakdown' => $hasBreakdown,
                'history_days' => $historyDays,
            ],
            // Teks definisi dari server supaya klien tidak mengarang artinya.
            'definitions' => [
                'views' => 'Perkiraan, bukan hitungan pasti: pengunjung yang memblokir skrip atau mematikan JavaScript tidak terhitung.',
                'unique_visitors' => 'Dihitung per hari. Orang yang sama di dua hari terhitung dua pengunjung.',
            ],
        ];

        if ($hasBreakdown) {
            $data['breakdown'] = [
                'items' => collect(self::BREAKDOWN)->map(fn (array $def, string $key) => [
                    'key' => $key,
                    'label' => $def[1],
                    'total' => $totals[$key],
                ])->values()->all(),
            ];
        }

        return response()->json(['data' => $data]);
    }
}
