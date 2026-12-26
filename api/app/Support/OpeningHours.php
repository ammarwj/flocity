<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Penjawab tunggal "sedang buka atau tidak" untuk jam buka entitas
 * (`entity_details.operating_hours`). Bentuknya dijaga
 * `ValidatesOperatingHours`.
 *
 * Jamnya jam setempat, jadi butuh zona wilayah entitas: 08.00 di Kupang
 * bukan 08.00 di Jakarta. Tanpa provinsi, zonanya tidak ditebak.
 */
class OpeningHours
{
    /** 0 = Minggu, sama dengan `dayOfWeek` Carbon. */
    private const DAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    /** Kode provinsi Kemendagri di luar WIB. */
    private const WITA = ['51', '52', '53', '63', '64', '65', '71', '72', '73', '74', '75', '76'];

    private const WIT = ['81', '82', '91', '92', '93', '94', '95', '96'];

    /** @return array{name: string, label: string}|null */
    public static function zone(?string $provinceCode): ?array
    {
        return match (true) {
            $provinceCode === null => null,
            in_array($provinceCode, self::WITA, true) => ['name' => 'Asia/Makassar', 'label' => 'WITA'],
            in_array($provinceCode, self::WIT, true) => ['name' => 'Asia/Jayapura', 'label' => 'WIT'],
            default => ['name' => 'Asia/Jakarta', 'label' => 'WIB'],
        };
    }

    /**
     * Bentuk yang disimpan: tujuh hari lengkap, atau hanya `always_open`.
     * `null` = tidak ada hari yang buka, sama dengan belum diisi.
     *
     * @param  array<string, mixed>|null  $input
     * @return array<string, mixed>|null
     */
    public static function normalize(?array $input): ?array
    {
        if ($input['always_open'] ?? false) {
            return ['always_open' => true];
        }

        $week = [];
        foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as $day) {
            $slot = $input[$day] ?? null;
            $week[$day] = $slot ? ['open' => $slot['open'], 'close' => $slot['close']] : null;
        }

        return array_filter($week) === [] ? null : $week;
    }

    /**
     * Buka: `closes_at` (null = 24 jam). Tutup: `opens_at`, `opens_in_days`
     * (0 = hari ini), `opens_on`. Tutup lebih awal dari buka = lewat tengah
     * malam, jadi giliran kemarin ikut diperiksa.
     *
     * @param  array<string, mixed>  $hours
     * @return array{is_open: bool, closes_at?: string|null, opens_at?: string, opens_in_days?: int, opens_on?: string}|null
     */
    public static function status(array $hours, string $timezone): ?array
    {
        if ($hours['always_open'] ?? false) {
            return ['is_open' => true, 'closes_at' => null];
        }

        $now = CarbonImmutable::now($timezone);

        foreach ([-1, 0] as $offset) {
            $date = $now->addDays($offset);
            $slot = $hours[self::DAYS[$date->dayOfWeek]] ?? null;
            if (! $slot) {
                continue;
            }
            $open = $date->setTimeFromTimeString($slot['open']);
            $close = $date->setTimeFromTimeString($slot['close']);
            if ($close <= $open) {
                $close = $close->addDay();
            }
            if ($now >= $open && $now < $close) {
                return ['is_open' => true, 'closes_at' => $slot['close']];
            }
        }

        for ($offset = 0; $offset <= 7; $offset++) {
            $date = $now->addDays($offset);
            $day = self::DAYS[$date->dayOfWeek];
            $slot = $hours[$day] ?? null;
            if ($slot && $date->setTimeFromTimeString($slot['open']) > $now) {
                return ['is_open' => false, 'opens_at' => $slot['open'], 'opens_in_days' => $offset, 'opens_on' => $day];
            }
        }

        return null;
    }
}
