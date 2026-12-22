<?php

namespace App\Rules;

use App\Support\MidtransFinishUrl;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Templat `callbacks.finish` yang diketik super admin. Divalidasi SAAT
 * TULIS, karena yang lolos di sini adalah tujuan tiap pembeli sesudah
 * membayar.
 *
 * Ditolak: skema selain http/https (dan http di production), spasi,
 * kontrol, backslash, userinfo, host di luar domain web Flocity, dan
 * placeholder yang tidak dikenal. Yang terakhir itu penjaga salah ketik:
 * `{invoce}` akan terkirim apa adanya dan halaman status tidak pernah tahu
 * tagihan mana yang dimaksud, tanpa satu pun error.
 */
class MidtransFinishUrlTemplate implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || strlen($value) > 500) {
            $fail('URL tidak valid atau terlalu panjang (maksimal 500 karakter).');

            return;
        }

        preg_match_all('/\{[^}]*\}/', $value, $found);
        $unknown = array_values(array_diff($found[0], MidtransFinishUrl::PLACEHOLDERS));

        if ($unknown !== []) {
            $fail('Placeholder tidak dikenal: '.implode(', ', $unknown).'. Yang tersedia: '.implode(', ', MidtransFinishUrl::PLACEHOLDERS).'.');

            return;
        }

        // Diperiksa sesudah placeholder diganti contoh nilai, supaya `{`
        // dan `}` tidak membuat URL yang sah tampak rusak.
        $sample = MidtransFinishUrl::render($value, '01ENTITYSAMPLE0000000000AA', '01INVOICESAMPLE000000000AA');

        $scheme = app()->isProduction() ? 'https' : 'https?';

        if (! preg_match('#^'.$scheme.'://[^/?\#]+#i', $sample) || preg_match('/[\x00-\x20\x7f\\\\]/', $sample)) {
            $fail(app()->isProduction()
                ? 'URL harus diawali https:// dan tidak boleh mengandung spasi.'
                : 'URL harus diawali http:// atau https:// dan tidak boleh mengandung spasi.');

            return;
        }

        $parts = parse_url($sample);

        if ($parts === false || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            $fail('URL tidak valid.');

            return;
        }

        $host = strtolower(rtrim($parts['host'], '.'));

        foreach (MidtransFinishUrl::allowedHosts() as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return;
            }
        }

        $fail('URL harus mengarah ke domain Flocity ('.implode(', ', MidtransFinishUrl::allowedHosts()).').');
    }
}
