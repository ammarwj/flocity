<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

/**
 * Lanjutkan pembayaran invoice yang masih menunggu, atau ganti metodenya.
 *
 * Midtrans mengunci satu order ke metode yang sudah dipilih, dan `order_id`
 * yang sama tidak bisa dipakai lagi. Jadi:
 *
 *  - belum memilih metode: token Snap baru untuk order yang SAMA;
 *  - sudah memilih: order lama DIBATALKAN di Midtrans, lalu invoice
 *    pengganti terbit lewat jalur checkout biasa. Pembatalan harus berhasil
 *    lebih dulu; dua order yang sama-sama bisa dibayar berarti bayar dobel;
 *  - sudah dibayar: ditolak.
 *
 * Class ini TIDAK menulis status invoice lama. `failed` datang dari
 * notifikasi `cancel` Midtrans lewat `PaymentNotificationService`, seperti
 * status lain (`PaymentStatusSingleWriterTest`).
 */
class InvoicePaymentService
{
    /** Order ini sudah tidak bisa dibayar, jadi tidak ada yang perlu dibatalkan. */
    private const CLOSED = ['cancel', 'expire', 'deny', 'failure'];

    /** Menunggu dibayar dan masih bisa dibatalkan. */
    private const CANCELLABLE = ['pending', 'authorize'];

    public function __construct(
        private readonly MidtransSnapService $midtrans,
        private readonly SubscriptionCheckoutService $checkout,
        private readonly CheckoutQuoteService $quotes,
        private readonly DiscountCodeResolver $discounts,
    ) {}

    /**
     * @return array{invoice: Invoice, snap_token: ?string, redirect_url: ?string}
     */
    public function reopen(User $actor, Invoice $invoice): array
    {
        // Klik ganda: tanpa kunci, dua request sama-sama menerbitkan
        // invoice pengganti yang dua-duanya bisa dibayar.
        $lock = Cache::lock('invoice-payment:'.$invoice->id, 60);

        if (! $lock->get()) {
            throw new ConflictHttpException('Pembayaran sedang disiapkan. Tunggu sebentar.');
        }

        try {
            return $this->reopenLocked($actor, $invoice->refresh());
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{invoice: Invoice, snap_token: ?string, redirect_url: ?string}
     */
    private function reopenLocked(User $actor, Invoice $invoice): array
    {
        if ($invoice->status !== 'pending') {
            throw new ConflictHttpException('Tagihan ini sudah tidak menunggu pembayaran.');
        }

        $status = $this->ask(fn (): ?string => $this->midtrans->status($invoice));

        if ($status === null && $invoice->due_at->isFuture()) {
            return $this->ask(fn (): array => $this->checkout->open($invoice));
        }

        if ($status !== null && ! in_array($status, [...self::CLOSED, ...self::CANCELLABLE], true)) {
            throw new ConflictHttpException('Pembayaran tagihan ini sudah diterima dan sedang dikonfirmasi.');
        }

        // Diperiksa SEBELUM membatalkan: pembeli tidak boleh kehilangan QRIS
        // atau nomor VA-nya hanya untuk tahu penggantinya tidak bisa terbit.
        $plan = $this->assertCanReissue($invoice);

        if (in_array($status, self::CANCELLABLE, true)) {
            $this->ask(fn () => $this->midtrans->cancel($invoice));

            AuditLog::record(
                actorId: $actor->id,
                actorType: 'user',
                action: 'invoice.payment_method_changed',
                subjectType: 'invoice',
                subjectId: $invoice->id,
                changes: ['number' => $invoice->number, 'entity_id' => $invoice->entity_id],
            );
        }

        return $this->ask(fn (): array => $this->checkout->start(
            $actor,
            $invoice->entity,
            $plan,
            $invoice->billing_period_snapshot,
            $invoice->discount_code_snapshot,
        ));
    }

    private function assertCanReissue(Invoice $invoice): Plan
    {
        $plan = $invoice->plan;

        if ($plan === null || ! $plan->is_active) {
            throw ValidationException::withMessages(['plan' => 'Paket ini sudah tidak dijual. Pilih paket lain.']);
        }

        $discount = $invoice->discount_code_snapshot !== null
            ? $this->discounts->resolve($invoice->discount_code_snapshot, $invoice->entity)
            : null;

        $quote = $this->quotes->quote($invoice->entity, $plan, $invoice->billing_period_snapshot, $discount);

        if (! $quote['available'] || $quote['discount_error'] !== null) {
            throw ValidationException::withMessages([
                'plan' => $quote['discount_error'] ?? 'Paket ini tidak bisa dibeli lagi untuk entitas ini. Pilih paket lain.',
            ]);
        }

        return $plan;
    }

    /**
     * Midtrans tidak menjawab atau menolak: pesan yang bisa dibaca pembeli,
     * dan tidak ada langkah berikutnya yang berjalan.
     *
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function ask(callable $call): mixed
    {
        try {
            return $call();
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            throw new ServiceUnavailableHttpException(null, 'Metode bayar belum bisa diganti. Coba beberapa saat lagi.', $e);
        }
    }
}
