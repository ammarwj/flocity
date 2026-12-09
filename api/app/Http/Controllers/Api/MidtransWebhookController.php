<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessPaymentWebhook;
use App\Models\PaymentWebhook;
use App\Services\MidtransSignatureVerifier;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Notifikasi pembayaran Midtrans (PRD §7.2 langkah 6–7,
 * docs/phase2-progress.md Tahap 4).
 *
 * TIPIS dengan sengaja: verifikasi tanda tangan → simpan baris →
 * dispatch job → balas. Tidak ada pemetaan status, tidak ada penulisan
 * `payments`/`invoices`, tidak ada aktivasi di sini. Semua itu ada di
 * `PaymentNotificationService`, dijalankan queue.
 *
 * Rute ini PUBLIK — Midtrans tidak punya token kita. Yang
 * mengotentikasinya adalah `signature_key`, bukan `auth:api`, dan
 * `PublicRouteNoGuardTest` mendaftarkannya sebagai publik secara SENGAJA
 * supaya audit keamanan berikutnya tidak membacanya sebagai kebocoran.
 *
 * `\Midtrans\Notification` SENGAJA tidak dipakai (§0.6): ia membaca
 * `php://input` langsung, tidak memverifikasi tanda tangan sama sekali,
 * dan memanggil HTTP keluar di dalam constructor-nya. Body dibaca lewat
 * `Request` Laravel biasa.
 */
class MidtransWebhookController extends Controller
{
    /**
     * `gateway` untuk baris yang tanda tangannya TIDAK valid.
     *
     * Kenapa bukan `'midtrans'` yang sama: kunci idempotensi adalah
     * `UNIQUE (gateway, order_id, transaction_status)`. Kalau notifikasi
     * palsu disimpan dengan `gateway = 'midtrans'`, ia MENEMPATI kunci
     * itu — dan notifikasi SAH yang menyusul untuk order + status yang
     * sama akan gagal `INSERT`, ditafsirkan "sudah diproses", lalu
     * dilewati. Hasilnya: pelanggan membayar, langganannya tidak pernah
     * aktif, dan penyerang hanya perlu mengirim satu payload karangan
     * lebih dulu.
     *
     * Dengan nilai terpisah, jejak auditnya tetap tersimpan utuh (ERD §5
     * mewajibkannya) tanpa memblokir jalur yang sah.
     */
    private const UNVERIFIED_GATEWAY = 'midtrans_unverified';

    /**
     * Batas ukuran payload yang diterima sama sekali.
     *
     * Notifikasi Midtrans sungguhan berukuran ~1 KB. Tanpa batas,
     * siapa pun di internet bisa menitipkan payload megabyte ke
     * `payment_webhooks` 60× per menit lewat jalur TANDA TANGAN TIDAK
     * VALID — yang memang disimpan dengan sengaja sebagai jejak audit.
     * Jejak audit yang bisa diisi orang lain sampai disk penuh bukan
     * jejak audit. Terbukti lewat serangan nyata 2026-12-09: satu
     * request 2 MB tersimpan utuh.
     */
    private const MAX_PAYLOAD_BYTES = 64 * 1024;

    public function handle(Request $request, MidtransSignatureVerifier $verifier): JsonResponse
    {
        if (strlen($request->getContent()) > self::MAX_PAYLOAD_BYTES) {
            return response()->json([
                'message' => 'Notifikasi tidak dikenali.',
            ], 422);
        }

        $payload = $request->all();

        /*
         * Setiap field diambil HANYA kalau ia skalar.
         *
         * `(string) $payload['order_id']` pada array melempar
         * `ErrorException: Array to string conversion` — 500, dan dengan
         * `APP_DEBUG=true` ia membalas seluruh stack trace berisi path
         * absolut aplikasi dan daftar middleware. Terbukti lewat
         * serangan nyata 2026-12-09 pada lima field sekaligus.
         *
         * Field bertipe array bukan notifikasi Midtrans dalam bentuk apa
         * pun, jadi ia diperlakukan sama dengan payload tanpa
         * `order_id`: 422, tidak disimpan.
         */
        $orderId = $this->scalar($payload, 'order_id');
        $transactionStatus = $this->scalar($payload, 'transaction_status');
        $signatureKey = $this->scalar($payload, 'signature_key');
        $statusCode = $this->scalar($payload, 'status_code');
        // APA ADANYA sebagai string. Midtrans mengirim `"20000.00"`;
        // cast ke int/float menghasilkan hash yang berbeda dan menolak
        // setiap notifikasi yang sah (§0.6).
        $grossAmount = $this->scalar($payload, 'gross_amount');

        if ($orderId === null || $transactionStatus === null
            || $signatureKey === null || $statusCode === null || $grossAmount === null) {
            return response()->json([
                'message' => 'Notifikasi tidak dikenali.',
            ], 422);
        }

        if ($orderId === '' || $transactionStatus === '') {
            // Bukan notifikasi Midtrans yang bisa dikenali sama sekali.
            // Tidak disimpan: tanpa `order_id` dan `transaction_status`,
            // barisnya tidak punya kunci idempotensi dan tidak bisa
            // dihubungkan ke pembayaran mana pun — ia hanya akan jadi
            // tempat sampah yang bisa diisi siapa saja dari internet.
            return response()->json([
                'message' => 'Notifikasi tidak dikenali.',
            ], 422);
        }

        $valid = $verifier->verify($orderId, $statusCode, $grossAmount, $signatureKey);

        $webhook = $this->store(
            gateway: $valid ? 'midtrans' : self::UNVERIFIED_GATEWAY,
            orderId: $orderId,
            transactionStatus: $transactionStatus,
            signatureKey: $signatureKey,
            payload: $payload,
        );

        if (! $valid) {
            // Disimpan (jejak audit), TIDAK dilanjutkan ke job, dan
            // balasannya BUKAN 200 — 200 ke tanda tangan palsu membuat
            // penyerang tidak bisa dibedakan dari Midtrans di log
            // mana pun.
            return response()->json([
                'message' => 'Tanda tangan notifikasi tidak valid.',
            ], 403);
        }

        if ($webhook === null) {
            /*
             * `INSERT` gagal karena unique violation: notifikasi yang
             * SAMA sudah pernah tiba. Ini perilaku NORMAL Midtrans,
             * bukan anomali — dan idempotensinya datang dari constraint
             * database, bukan dari `if ($sudahDiproses)` yang akan
             * dilewati dua request bersamaan.
             *
             * Dibalas 200 TANPA dispatch job lagi. 500 di sini membuat
             * Midtrans mengirim lagi, selamanya.
             */
            return response()->json(['message' => 'Notifikasi sudah diterima.']);
        }

        ProcessPaymentWebhook::dispatch($webhook->id);

        return response()->json(['message' => 'Notifikasi diterima.']);
    }

    /**
     * Nilai field sebagai string, atau `null` kalau ia BUKAN skalar.
     *
     * Field yang hilang dianggap `''` (ketiadaan adalah keadaan yang
     * sah: `fraud_status` tidak selalu ada), tapi field yang ADA dengan
     * tipe array/objek adalah payload yang tidak mungkin datang dari
     * Midtrans — dan satu-satunya alasan mengirimnya adalah mencari
     * error yang membocorkan isi perut aplikasi.
     *
     * @param  array<string, mixed>  $payload
     */
    private function scalar(array $payload, string $key): ?string
    {
        if (! array_key_exists($key, $payload) || $payload[$key] === null) {
            return '';
        }

        $value = $payload[$key];

        if (is_array($value) || is_object($value)) {
            return null;
        }

        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            default => (string) $value,
        };
    }

    /**
     * `null` berarti baris itu sudah ada (unique violation) — bukan
     * berarti gagal.
     *
     * @param  array<string, mixed>  $payload
     */
    private function store(
        string $gateway,
        string $orderId,
        string $transactionStatus,
        string $signatureKey,
        array $payload,
    ): ?PaymentWebhook {
        try {
            /*
             * Dibungkus `DB::transaction()` supaya `INSERT` yang gagal
             * punya SAVEPOINT untuk di-rollback.
             *
             * Ini WAJIB di PostgreSQL, bukan gaya: satu statement yang
             * gagal MEMBATALKAN seluruh transaction, dan setiap query
             * sesudahnya membalas `25P02 current transaction is
             * aborted`. Jadi menangkap `QueryException` saja tidak
             * cukup — tanpa savepoint, notifikasi kembar (yang memang
             * perilaku NORMAL Midtrans) membalas 500, dan Midtrans yang
             * menerima 500 mengirim lagi, selamanya.
             *
             * Terbukti lewat test: `duplicate notification produces one
             * activation` membalas 500 sebelum savepoint ini ada.
             */
            return DB::transaction(fn (): PaymentWebhook => PaymentWebhook::create([
                'gateway' => $gateway,
                'order_id' => $orderId,
                'transaction_status' => $transactionStatus,
                'signature_key' => $signatureKey !== '' ? $signatureKey : null,
                'payload' => $payload,
            ]));
        } catch (QueryException $e) {
            // 23505 = unique_violation (PostgreSQL). Dicocokkan dari
            // SQLSTATE, bukan dari teks pesan.
            if ($e->getCode() === '23505') {
                return null;
            }

            throw $e;
        }
    }
}
