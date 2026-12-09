<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * SATU-SATUNYA pembuat `invoices`, dan SATU-SATUNYA penghasil
 * `invoices.number` (docs/phase2-progress.md Tahap 4). Nomor invoice
 * yang dirakit di dua tempat akan bentrok tepat saat dua orang checkout
 * bersamaan — dan `number` juga dipakai sebagai `order_id` Midtrans,
 * jadi bentrokannya bukan hanya kosmetik: dua invoice ber-`order_id`
 * sama membuat webhook tidak bisa menentukan mana yang dibayar.
 *
 * Ia TIDAK menulis `invoices.status` apa pun selain `pending` awal.
 * `paid`/`failed`/`expired`/`refunded` hanya ditulis
 * `PaymentNotificationService` (§0.5) — ditegakkan test statis
 * `PaymentStatusSingleWriterTest`.
 *
 * SNAPSHOT adalah seluruh alasan class ini ada (PRD §2.2 aturan 10):
 * harga dibaca dari `plans` TEPAT SEKALI, di sini, lalu dibekukan ke
 * `amount` + `plan_name_snapshot` + `billing_period_snapshot` +
 * `period_start`/`period_end`. Sesudah itu tidak ada kode mana pun yang
 * boleh menghitung ulang nominal tagihan dari `plans`.
 */
class InvoiceService
{
    /**
     * Berapa kali mencoba merakit nomor sebelum menyerah. Tabrakan
     * nomor acak 10 karakter dalam satu bulan praktis nol, jadi tiga
     * percobaan sudah lebih dari cukup — ini ada supaya kegagalan
     * UNIQUE tidak muncul ke user sebagai 500 pada percobaan pertama
     * yang sangat tidak mujur, bukan karena tabrakan diharapkan.
     */
    private const NUMBER_ATTEMPTS = 3;

    /**
     * Terbitkan invoice `pending` untuk satu periode langganan.
     *
     * `$billingPeriod` salah satu dari `monthly`/`yearly` (sudah
     * divalidasi `StoreCheckoutRequest`; CHECK constraint di tabel
     * adalah jaring pengamannya).
     */
    public function issue(User $actor, Entity $entity, Plan $plan, string $billingPeriod): Invoice
    {
        // Harga dibaca SEKALI, di sini. Tidak ada pengali
        // bulanan→tahunan di kode (keputusan user 2026-12-09 poin 4:
        // 10× hidup di seeder saja) — harga tahunan yang dihitung saat
        // checkout akan diam-diam mengabaikan angka yang admin setel di
        // dashboard.
        $amount = $billingPeriod === 'yearly'
            ? (int) ($plan->price_yearly ?? 0)
            : (int) $plan->price_monthly;

        $issuedAt = now();
        $periodStart = $issuedAt->copy();
        $periodEnd = $billingPeriod === 'yearly'
            ? $periodStart->copy()->addYear()
            : $periodStart->copy()->addMonth();

        $invoice = $this->createWithUniqueNumber([
            'entity_id' => $entity->id,
            'user_id' => $actor->id,
            'plan_id' => $plan->id,
            'plan_name_snapshot' => $plan->name,
            'billing_period_snapshot' => $billingPeriod,
            'amount' => $amount,
            'status' => 'pending',
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'issued_at' => $issuedAt,
            'due_at' => $this->dueAt($issuedAt),
        ]);

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'invoice.issued',
            subjectType: 'invoice',
            subjectId: $invoice->id,
            changes: [
                'number' => $invoice->number,
                'entity_id' => $entity->id,
                'plan_name_snapshot' => $invoice->plan_name_snapshot,
                'billing_period_snapshot' => $invoice->billing_period_snapshot,
                'amount' => $invoice->amount,
            ],
        );

        return $invoice;
    }

    /**
     * `due_at` dihitung dari `config('midtrans.payment_expiry_*')` —
     * nilai yang SAMA yang dikirim ke Snap sebagai `custom_expiry`. Dua
     * angka berbeda berarti invoice yang tertulis jatuh tempo besok
     * padahal Midtrans sudah menutup pembayarannya sore ini.
     */
    private function dueAt(Carbon $issuedAt): Carbon
    {
        $duration = (int) config('midtrans.payment_expiry_duration', 24);
        $unit = (string) config('midtrans.payment_expiry_unit', 'hour');

        return match ($unit) {
            'minute' => $issuedAt->copy()->addMinutes($duration),
            'day' => $issuedAt->copy()->addDays($duration),
            default => $issuedAt->copy()->addHours($duration),
        };
    }

    /**
     * Format nomor: `INV-{YYYYMM}-{10 karakter base32 ULID}`.
     *
     * Dapat dibaca manusia (bulan terbitnya langsung terlihat saat
     * dukungan membaca keluhan) tapi TIDAK berurutan — nomor berurutan
     * global membocorkan laju transaksi Flo City ke setiap pelanggan
     * yang melihat invoicenya sendiri, dan membutuhkan penghitung
     * terkunci yang jadi titik serialisasi di jalur checkout.
     *
     * Keunikan BUKAN mengandalkan keacakan: `invoices.number UNIQUE`
     * adalah penegaknya, dan tabrakan ditangkap di sini lalu dicoba
     * ulang. Mengandalkan random saja berarti tabrakan muncul sebagai
     * 500 ke pembeli yang sedang memegang kartunya.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createWithUniqueNumber(array $attributes): Invoice
    {
        for ($attempt = 1; $attempt <= self::NUMBER_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(fn (): Invoice => Invoice::create(
                    $attributes + ['number' => $this->nextNumber()]
                ));
            } catch (QueryException $e) {
                if ($attempt === self::NUMBER_ATTEMPTS || ! $this->isUniqueViolation($e)) {
                    throw $e;
                }
            }
        }

        // Tidak terjangkau: loop di atas selalu `return` atau `throw`.
        throw new \RuntimeException('Gagal menerbitkan nomor invoice.');
    }

    private function nextNumber(): string
    {
        return 'INV-'.now()->format('Ym').'-'.substr((string) Str::ulid(), -10);
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        // 23505 = unique_violation (PostgreSQL). Dicocokkan dari SQLSTATE,
        // bukan dari teks pesan — teks pesan berubah antar versi driver.
        return $e->getCode() === '23505';
    }
}
