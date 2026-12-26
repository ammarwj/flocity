<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Hanya tautan Google Maps: pengunjung menekan "Petunjuk arah" dan percaya
 * tujuannya peta. Path-nya ikut diperiksa karena `google.com/url?q=` dan
 * `goo.gl/<apa saja>` bisa mengalihkan ke situs mana pun; `..` ditolak karena
 * browser menormalkannya (`/maps/../url`).
 */
class GoogleMapsUrl implements ValidationRule
{
    private const PATTERN = '~^https://(?:'
        .'maps\.app\.goo\.gl/[^\s/?#]+'
        .'|goo\.gl/maps/[^\s/?#]+'
        .'|(?:www\.)?google\.(?:com|co\.id)/maps(?=[/?#]|\z)'
        .'|maps\.google\.(?:com|co\.id)(?:/maps(?=[/?#]|\z)|/?(?=[?#]|\z))'
        .')[^\s\\\\\x00-\x1f\x7f]*\z~i';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (
            ! is_string($value)
            || preg_match(self::PATTERN, $value) !== 1
            || preg_match('~(?:\.|%2e){2}~i', (string) parse_url($value, PHP_URL_PATH)) === 1
        ) {
            $fail('Tempel tautan dari tombol Bagikan di Google Maps, misalnya https://maps.app.goo.gl/...');
        }
    }
}
