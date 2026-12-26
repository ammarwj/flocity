<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * SATU-SATUNYA pembaca aman untuk query/input param yang DIHARAPKAN
 * string tunggal, dari sumber yang TIDAK terpercaya (request anonim
 * maupun admin) — audit `security` 2026-12-10 (Phase 3).
 *
 * `$request->string($key)` membungkus nilai dengan
 * `Illuminate\Support\Stringable`, yang men-cast `(string) $value` di
 * constructor-nya. Kalau klien mengirim `?q[]=a` (array), cast itu
 * memicu warning PHP "Array to string conversion" — dan
 * `HandleExceptions` aplikasi ini (default Laravel) mengubah warning
 * jadi `ErrorException`, jadi endpoint publik membalas 500 berisi
 * stack trace lengkap ke SIAPA PUN yang mengirim array di query
 * string manapun. Dibuktikan lewat HTTP nyata sebelum perbaikan ini:
 * `GET /api/public-services?q[]=a` dan `GET /api/directory?q[]=a`
 * membalas 500 "Array to string conversion".
 *
 * Bentuk respons yang DIPILIH untuk param bertipe salah: DIABAIKAN
 * (fallback ke default/null), BUKAN 422. Alasannya: param ini semua
 * FILTER OPSIONAL pada endpoint GET publik maupun admin (`q`,
 * `category`, `status`, dkk) — endpoint pencarian/daftar tidak punya
 * Form Request yang memvalidasi query string, dan menambahkannya
 * khusus untuk menolak bentuk array berarti setiap filter butuh Form
 * Request baru untuk satu kasus tepi. Mengabaikan filter yang rusak
 * dan tetap membalas 200 dengan hasil default konsisten dengan
 * perilaku Laravel untuk query param yang hilang sama sekali — klien
 * yang mengirim bentuk salah mendapat daftar tak terfilter, bukan
 * error yang mengekspos detail server.
 */
class QueryParam
{
    /**
     * Baca satu param sebagai string TRIMMED, atau `$default` kalau
     * nilainya bukan string scalar (array, dsb). TIDAK PERNAH
     * men-cast array/objek jadi string.
     */
    public static function string(Request $request, string $key, ?string $default = null): ?string
    {
        $value = $request->input($key, $default);

        if (! is_string($value)) {
            return $default;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? $default : $trimmed;
    }

    /**
     * `?per_page=` untuk daftar publik: 1 sampai 100, selain itu 20. Batas
     * atasnya menjaga satu request anonim tidak menarik seluruh tabel.
     */
    public static function perPage(Request $request, int $default = 20, int $max = 100): int
    {
        $value = filter_var(self::string($request, 'per_page'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return $value === false ? $default : min($value, $max);
    }
}
