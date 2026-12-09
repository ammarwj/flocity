<?php

namespace App\Services;

/**
 * Verifikasi `signature_key` notifikasi Midtrans
 * (docs/phase2-progress.md §0.6).
 *
 * Ini PENGECUALIAN YANG DISENGAJA terhadap invarian CLAUDE.md "jangan
 * bangun dari nol", dan alasannya ditulis di §0.6 sesuai aturan section
 * itu: `\Midtrans\Notification` yang ada di SDK **tidak memverifikasi
 * tanda tangan sama sekali** — ia membaca `php://input` langsung
 * (melewati `Request` Laravel) lalu memanggil `Transaction::status()`,
 * yaitu satu HTTP keluar di dalam constructor. Yang kita butuhkan adalah
 * satu baris hash, dan library yang ada tidak melakukannya.
 *
 * Rumus Midtrans: `sha512(order_id + status_code + gross_amount +
 * server_key)`.
 *
 * `$grossAmount` masuk APA ADANYA sebagai STRING. Midtrans mengirim
 * `"20000.00"`; mengubahnya jadi int/float lalu kembali jadi string
 * menghasilkan `"20000"`, hash yang berbeda, dan setiap notifikasi yang
 * sah ditolak. Signature-nya memang tentang byte yang dikirim, bukan
 * tentang nilai numeriknya — itu sebabnya tipe parameternya `string`
 * dan tidak ada cast di mana pun di file ini.
 *
 * Perbandingan lewat `hash_equals()`, bukan `===`: timing-safe, dan
 * biayanya nol.
 */
class MidtransSignatureVerifier
{
    public function verify(
        string $orderId,
        string $statusCode,
        string $grossAmount,
        string $signatureKey,
    ): bool {
        $serverKey = (string) config('midtrans.server_key');

        if ($serverKey === '') {
            // Server key kosong berarti SEMUA tanda tangan akan
            // dihitung dengan kunci kosong — dan penyerang yang tahu
            // itu bisa menghitungnya sendiri. Lingkungan tanpa kunci
            // menolak semua notifikasi, bukan menerima semuanya.
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expected, $signatureKey);
    }
}
