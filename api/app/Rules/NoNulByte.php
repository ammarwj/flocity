<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Menolak NUL byte (`\0`) — bukan memotongnya. Pemotongan diam-diam
 * membuat pengirim bisa menyembunyikan isi dari pembacanya (audit
 * Phase 3 temuan 12), dan PostgreSQL menolak `\u0000` di `text`/`jsonb`
 * dengan error 500 kalau lolos sampai ke database.
 */
class NoNulByte implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $values = is_array($value) ? $value : [$value];

        foreach ($values as $v) {
            if (is_string($v) && str_contains($v, "\0")) {
                $fail('Isian mengandung karakter yang tidak diizinkan.');

                return;
            }
        }
    }
}
