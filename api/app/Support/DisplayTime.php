<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * SATU tempat yang menjawab "jam dan hari apa ini bagi pembaca".
 * Penyimpanan tetap UTC (`app.timezone`); tanggal yang dibaca orang dan
 * batas "hari" memakai `app.display_timezone`.
 *
 * Nilai yang dipakai di query WAJIB `->utc()` dulu: query builder
 * memformat tanggal tanpa mengonversi zonanya, jadi 00.00 WIB terkirim
 * sebagai 00.00 UTC.
 */
class DisplayTime
{
    public static function timezone(): string
    {
        return (string) (config('app.display_timezone') ?: config('app.timezone'));
    }

    public static function local(DateTimeInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone(self::timezone());
    }

    /** Tanggal berbahasa Indonesia, tidak bergantung `APP_LOCALE`. */
    public static function format(DateTimeInterface $moment, string $format): string
    {
        return self::local($moment)->locale('id')->translatedFormat($format);
    }

    /** Hari ini, pukul 00.00 di zona tampilan. */
    public static function today(): CarbonImmutable
    {
        return self::local(now())->startOfDay();
    }
}
