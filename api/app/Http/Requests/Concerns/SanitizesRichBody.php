<?php

namespace App\Http\Requests\Concerns;

use Stevebauman\Purify\Facades\Purify;

/**
 * `body` HTML dari text editor (artikel dan sub halaman). SATU-SATUNYA tempat
 * ia disanitasi: sebelum divalidasi, jadi yang diperiksa sama dengan yang
 * disimpan. Pasangkan dengan aturan `required` dan `max:MAX_BODY`.
 */
trait SanitizesRichBody
{
    protected const MAX_BODY = 50000;

    protected function prepareForValidation(): void
    {
        $body = $this->input('body');

        // Yang kelewat panjang tidak dibersihkan dulu, langsung ditolak `max`.
        if (! is_string($body) || mb_strlen($body) > self::MAX_BODY) {
            return;
        }

        $clean = Purify::config('articles')->clean($body);
        $text = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Editor kosong mengirim `<p></p>`: tag tanpa teks sama dengan kosong.
        $this->merge(['body' => preg_match('/[^\s\x{00A0}]/u', $text) ? $clean : '']);
    }
}
