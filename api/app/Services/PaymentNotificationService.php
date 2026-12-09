<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentWebhook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SATU-SATUNYA penulis `payments.status` dan `invoices.status`, dan
 * SATU-SATUNYA pemanggil aktivasi langganan
 * (docs/phase2-progress.md §0.5). Halaman sukses, controller apa pun,
 * controller admin apa pun: TIDAK PERNAH menulis `paid`. Ditegakkan test
 * statis `PaymentStatusSingleWriterTest`, yang memindai `app/`.
 *
 * Dipanggil dari `ProcessPaymentWebhook` (queue), bukan dari request
 * webhook — controller webhook hanya verifikasi, simpan, dispatch.
 *
 * DUA aturan yang membentuk seluruh file ini:
 *
 * 1. **Payload hanya menentukan STATUS, tidak pernah JUMLAH maupun
 *    PAKET.** Nominal dan paket yang diaktifkan dibaca dari
 *    `Invoice` milik sistem. `$payload['gross_amount']` dipakai HANYA
 *    untuk dibandingkan dengan invoice, lalu dicatat — tidak pernah
 *    ditulis ke `payments.amount`.
 * 2. **Tidak ada `else` yang menelan status tak dikenal.** Midtrans
 *    mengirim lebih dari dua status, dan `else { activate(); }` adalah
 *    cara paling cepat mengaktifkan langganan yang pembayarannya
 *    justru gagal (CLAUDE.md "Pembayaran"). Status yang tidak ada di
 *    peta: dicatat sebagai warning, status TIDAK diubah.
 */
class PaymentNotificationService
{
    /**
     * Status internal yang sudah FINAL — notifikasi berikutnya tidak
     * boleh menulis ulang di atasnya, dan aktivasi tidak boleh berjalan
     * dua kali. Ini lapis kedua di atas idempotensi `UNIQUE (gateway,
     * order_id, transaction_status)`: constraint itu menangkap
     * notifikasi IDENTIK, sementara daftar ini menangkap job yang
     * di-retry queue dan notifikasi `settlement` yang menyusul
     * `capture` untuk order yang sama.
     */
    private const FINAL_STATUSES = ['paid', 'refunded'];

    public function __construct(
        private readonly SubscriptionActivationService $activation,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  notifikasi Midtrans yang tanda tangannya SUDAH diverifikasi
     * @param  int|null  $webhookId  baris `payment_webhooks` yang memicu pemanggilan ini
     */
    public function handle(array $payload, ?int $webhookId = null): void
    {
        $orderId = (string) ($payload['order_id'] ?? '');

        if ($orderId === '') {
            Log::warning('Notifikasi pembayaran tanpa order_id.', ['webhook_id' => $webhookId]);

            return;
        }

        $payment = Payment::where('gateway_order_id', $orderId)->first();

        // Fallback lewat `invoices.number`: baris `payments` dibuat
        // sesudah Snap berhasil, jadi ada jendela sempit di mana invoice
        // sudah ada tapi pembayarannya belum tercatat. Notifikasi yang
        // tiba di jendela itu tetap harus menemukan invoicenya.
        $invoice = $payment?->invoice
            ?? Invoice::where('number', $orderId)->first();

        if ($invoice === null) {
            // `order_id` yang tidak kita kenal. Tanda tangannya valid
            // (controller sudah memverifikasi), jadi ini bukan serangan
            // — kemungkinan besar notifikasi untuk merchant/lingkungan
            // lain yang salah alamat. Dicatat, tidak diproses.
            Log::warning('Notifikasi pembayaran untuk order_id yang tidak dikenal.', [
                'order_id' => $orderId,
                'webhook_id' => $webhookId,
            ]);

            return;
        }

        $transactionStatus = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = isset($payload['fraud_status']) ? (string) $payload['fraud_status'] : null;

        $internalStatus = $this->mapStatus($transactionStatus, $fraudStatus);

        if ($internalStatus === null) {
            // Status TIDAK dikenal — tidak ditelan diam-diam, dan
            // TIDAK mengubah status apa pun.
            Log::warning('Status transaksi Midtrans tidak dikenal; status pembayaran tidak diubah.', [
                'order_id' => $orderId,
                'transaction_status' => $transactionStatus,
                'fraud_status' => $fraudStatus,
                'webhook_id' => $webhookId,
            ]);

            return;
        }

        if (in_array($invoice->status, self::FINAL_STATUSES, true)) {
            // Invoice sudah final. Notifikasi menyusul (`settlement`
            // sesudah `capture`) dan job yang di-retry berhenti di sini
            // — satu aktivasi, satu baris `subscription_history`.
            //
            // Ini JALUR CEPAT, bukan gerbangnya: pemeriksaan yang
            // mengikat dilakukan ulang di dalam `commit()` atas baris
            // yang sudah di-LOCK. Pemeriksaan di sini membaca tanpa
            // lock, dan dua proses yang membacanya bersamaan sama-sama
            // lolos.
            $this->markProcessed($webhookId);

            return;
        }

        /*
         * KEBIJAKAN `gross_amount` LEBIH KECIL DARI INVOICE: DITOLAK.
         *
         * Dipilih dari dua opsi §0.5. Alasannya: `gross_amount` yang
         * dikirim Midtrans selalu sama dengan yang kita kirim saat
         * membuat transaksi, jadi nilai yang lebih kecil berarti salah
         * satu dari dua hal — payload dipalsukan, atau order dibuat di
         * luar jalur checkout kita. Keduanya bukan keadaan yang layak
         * diaktifkan "dengan nominal invoice saja", karena keduanya
         * berarti kita tidak tahu apa yang sebenarnya dibayar.
         *
         * Yang TIDAK dilakukan di sini, dan itu intinya: nominal payload
         * tidak pernah menggantikan `invoice.amount`. Ia hanya jadi
         * alasan untuk BERHENTI.
         */
        $payloadAmount = $this->payloadAmount($payload);

        if ($internalStatus === 'paid' && $payloadAmount !== null && $payloadAmount < $invoice->amount) {
            Log::warning('Nominal notifikasi lebih kecil dari invoice; pembayaran ditolak.', [
                'order_id' => $orderId,
                'invoice_amount' => $invoice->amount,
                'payload_amount' => $payloadAmount,
                'webhook_id' => $webhookId,
            ]);

            $this->commit(
                invoice: $invoice,
                payment: $payment,
                status: 'failed',
                fraudStatus: $fraudStatus,
                payload: $payload,
                webhookId: $webhookId,
                activate: false,
                extraChanges: [
                    'rejected_reason' => 'gross_amount_kurang_dari_invoice',
                    'payload_amount' => $payloadAmount,
                ],
            );

            return;
        }

        $this->commit(
            invoice: $invoice,
            payment: $payment,
            status: $internalStatus,
            fraudStatus: $fraudStatus,
            payload: $payload,
            webhookId: $webhookId,
            activate: $internalStatus === 'paid',
        );
    }

    /**
     * Pemetaan EKSPLISIT status Midtrans → status internal. `null`
     * berarti "tidak dikenal" dan penelepon TIDAK mengubah apa pun.
     *
     * `capture` + `fraud_status = 'challenge'` dipetakan ke `pending`,
     * bukan ke nilai `challenge` tersendiri: fakta "sedang ditinjau
     * fraud" hidup di kolom `fraud_status`, dan `payments.status`
     * memakai daftar nilai yang sama dengan `invoices.status` supaya
     * tidak ada pembaca yang perlu memetakan dua enum berbeda.
     */
    private function mapStatus(string $transactionStatus, ?string $fraudStatus): ?string
    {
        return match ($transactionStatus) {
            'capture' => match ($fraudStatus) {
                'accept', null, '' => 'paid',
                'challenge' => 'pending',
                // `fraud_status = 'deny'` → gagal, bukan pending.
                'deny' => 'failed',
                default => null,
            },
            'settlement' => 'paid',
            'pending' => 'pending',
            'deny', 'cancel' => 'failed',
            'expire' => 'expired',
            // Refund TIDAK memicu apa pun selain pencatatan status —
            // alur refund sengaja tidak dikerjakan Phase 2 (ERD §14
            // poin 7, PRD §8.6 "prosedur yang sesuai" belum ada).
            'refund', 'partial_refund' => 'refunded',
            default => null,
        };
    }

    /**
     * `gross_amount` datang sebagai string `"20000.00"`. Dibandingkan
     * sebagai rupiah penuh — bagian desimalnya selalu `.00` untuk IDR.
     * Perhatikan: nilai ini TIDAK pernah ditulis ke `payments.amount`;
     * ia hanya dibandingkan lalu dicatat.
     */
    private function payloadAmount(array $payload): ?int
    {
        if (! isset($payload['gross_amount'])) {
            return null;
        }

        $raw = (string) $payload['gross_amount'];

        if (! is_numeric($raw)) {
            return null;
        }

        return (int) floor((float) $raw);
    }

    /**
     * Satu transaction: `payments`, `invoices`, aktivasi, audit log,
     * `processed_at`. Semuanya atau tidak sama sekali — pembayaran yang
     * tercatat `paid` tanpa langganan aktif adalah keluhan dukungan yang
     * tidak punya jejak.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $extraChanges
     */
    private function commit(
        Invoice $invoice,
        ?Payment $payment,
        string $status,
        ?string $fraudStatus,
        array $payload,
        ?int $webhookId,
        bool $activate,
        array $extraChanges = [],
    ): void {
        DB::transaction(function () use ($invoice, $payment, $status, $fraudStatus, $payload, $webhookId, $activate, $extraChanges): void {
            /*
             * GERBANG IDEMPOTENSI YANG SESUNGGUHNYA: baris invoice
             * di-LOCK (`SELECT … FOR UPDATE`), lalu statusnya dibaca
             * ULANG di dalam lock.
             *
             * Pemeriksaan `FINAL_STATUSES` di `handle()` membaca tanpa
             * lock, dan dua notifikasi SAH yang berbeda untuk satu
             * invoice (`capture` lalu `settlement` — dua kunci
             * idempotensi berbeda, jadi `UNIQUE (gateway, order_id,
             * transaction_status)` tidak menangkapnya) bisa diproses
             * dua worker queue secara bersamaan. Keduanya membaca
             * `pending`, keduanya lolos, dan hasilnya DUA aktivasi plus
             * DUA baris `subscription_history` untuk satu pembayaran.
             *
             * Terbukti di container dev dengan dua proses PHP nyata yang
             * disinkronkan lewat barrier: `subscription_history` naik
             * dua baris. Audit keamanan 2026-12-09.
             *
             * `lockForUpdate()` membuat proses kedua MENUNGGU sampai
             * yang pertama commit, lalu membaca `paid` dan berhenti.
             */
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->first();

            if ($locked === null || in_array($locked->status, self::FINAL_STATUSES, true)) {
                $this->markProcessed($webhookId);

                return;
            }

            // Bekerja atas baris yang di-lock, bukan atas instance yang
            // dibaca sebelum lock — nilai di instance lama bisa sudah
            // basi justru pada kasus yang lock ini ada untuk menangani.
            $invoice = $locked;

            $paidAt = $status === 'paid' ? now() : null;

            $paymentAttributes = [
                'gateway_transaction_id' => isset($payload['transaction_id']) ? (string) $payload['transaction_id'] : null,
                'payment_type' => isset($payload['payment_type']) ? (string) $payload['payment_type'] : null,
                'status' => $status,
                'fraud_status' => $fraudStatus,
                'paid_at' => $paidAt,
                'raw_response' => $payload,
            ];

            // Dibaca ULANG di dalam lock: baris `payments` bisa dibuat
            // oleh pemanggilan lain di jendela antara `handle()` dan
            // lock ini, dan `Payment::create()` di bawah akan jadi baris
            // kedua untuk satu `gateway_order_id`.
            $payment ??= Payment::where('gateway_order_id', $invoice->number)->first();

            if ($payment !== null) {
                $payment->update($paymentAttributes);
            } else {
                // Notifikasi tiba sebelum baris `payments` tercatat
                // (jendela sempit antara `InvoiceService::issue()` dan
                // `Payment::create()` di controller checkout). Nominal
                // tetap dari INVOICE, bukan dari payload.
                $payment = Payment::create($paymentAttributes + [
                    'invoice_id' => $invoice->id,
                    'gateway' => 'midtrans',
                    'gateway_order_id' => $invoice->number,
                    'amount' => $invoice->amount,
                ]);
            }

            $invoice->update([
                'status' => $status,
                'paid_at' => $paidAt ?? $invoice->paid_at,
            ]);

            if ($activate) {
                // Hanya `Invoice` yang masuk — tidak ada satu angka pun
                // dari payload yang bisa sampai ke aktivasi.
                $this->activation->activate($invoice->fresh());
            }

            AuditLog::record(
                actorId: null,
                actorType: 'system',
                action: 'payment.'.$status,
                subjectType: 'invoice',
                subjectId: $invoice->id,
                changes: [
                    'order_id' => $invoice->number,
                    'transaction_status' => $payload['transaction_status'] ?? null,
                    'fraud_status' => $fraudStatus,
                    'invoice_amount' => $invoice->amount,
                    'activated' => $activate,
                ] + $extraChanges,
            );

            $this->markProcessed($webhookId);
        });
    }

    private function markProcessed(?int $webhookId): void
    {
        if ($webhookId === null) {
            return;
        }

        PaymentWebhook::where('id', $webhookId)->update(['processed_at' => now()]);
    }
}
