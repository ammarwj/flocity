<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * `target_url` iklan divalidasi SAAT TULIS (docs/phase4-progress.md
 * §0.7 poin 5). Endpoint klik membaca URL ini dari database lalu
 * mengalihkan; jadi apa pun yang lolos di sini adalah apa yang akan
 * dialihkan ke ribuan pengunjung dari domain kita.
 *
 * Ditolak: skema selain http/https (`javascript:`, `data:`, `file:`),
 * URL tanpa skema (`//evil.test`, `/etc/passwd`), spasi/kontrol/backslash
 * (browser menormalkan `\` jadi `/`), userinfo (`https://flocity.id@evil`),
 * host berupa IP atau tanpa titik, host dengan `%` (browser men-decode
 * host), dan host domain Flo City sendiri (persis atau subdomain).
 */
class SafeAdTargetUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || strlen($value) > 2048) {
            $fail('Tautan tujuan iklan tidak valid.');

            return;
        }

        if (! preg_match('#^https?://[^/?\#]+#i', $value) || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) {
            $fail('Tautan tujuan harus diawali http:// atau https:// dan tidak boleh mengandung spasi.');

            return;
        }

        $parts = parse_url($value);

        if ($parts === false || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            $fail('Tautan tujuan iklan tidak valid.');

            return;
        }

        $host = strtolower(rtrim($parts['host'], '.'));

        if (
            $host === ''
            || ! str_contains($host, '.')
            || str_contains($host, '%')
            || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false
        ) {
            $fail('Alamat tujuan iklan tidak valid.');

            return;
        }

        foreach (self::blockedHosts() as $blocked) {
            if ($host === $blocked || str_ends_with($host, '.'.$blocked)) {
                $fail('Tujuan iklan tidak boleh mengarah ke domain Flo City. Untuk mengiklankan profil entitas, pilih entitasnya.');

                return;
            }
        }
    }

    /**
     * @return list<string>
     */
    public static function blockedHosts(): array
    {
        $hosts = (array) config('ads.blocked_target_hosts', []);

        foreach ([config('app.frontend_url'), config('app.url')] as $own) {
            $host = parse_url((string) $own, PHP_URL_HOST);

            if (is_string($host) && $host !== '') {
                $hosts[] = $host;
            }
        }

        return array_values(array_unique(array_map(
            fn ($h) => strtolower(rtrim((string) $h, '.')),
            array_filter($hosts)
        )));
    }
}
