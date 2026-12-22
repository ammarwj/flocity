<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * PENULIS KEDUA status `paid`, dan satu-satunya yang bukan webhook
 * (keputusan user 2026-12-23: kode diskon yang menutup seluruh tagihan
 * langsung mengaktifkan paket, tanpa Midtrans).
 *
 * Invarian "lunas hanya karena webhook terverifikasi" ada supaya tidak ada
 * yang bisa menandai UANG sebagai sudah masuk tanpa bukti. Di sini tidak
 * ada uang yang ditunggu: nominal invoice 0, dan angka 0 itu dihitung
 * sistem sendiri (`CheckoutQuoteService`) dari kode diskon milik sistem,
 * bukan dari request. Karena itu jalurnya dibuat sesempit mungkin:
 *
 * - hanya menerima `Invoice`, tanpa nominal atau status dari luar;
 * - menolak (LogicException, bukan 422) invoice yang tidak `pending`,
 *   bernominal > 0, atau tanpa kode diskon ber-potongan. Pemanggil yang
 *   benar tidak pernah sampai ke sana, jadi kalau sampai, itu bug;
 * - mengunci baris invoice, jadi dua permintaan tidak mengaktifkan dua kali;
 * - mencatat audit log dengan aktor PEMBELI (`invoice.settled_by_discount`).
 *
 * Terdaftar di `PaymentStatusSingleWriterTest::ALLOWED_WRITERS` dan
 * dipindai `VerifiedNotPurchasableProbeTest`: paket gratis lewat diskon
 * tetap tidak menyentuh status verifikasi.
 */
class ZeroAmountSettlementService
{
    public function __construct(private readonly SubscriptionActivationService $activation) {}

    public function settle(Invoice $invoice, User $actor): Invoice
    {
        return DB::transaction(function () use ($invoice, $actor): Invoice {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (
                $locked->status !== 'pending'
                || $locked->amount !== 0
                || $locked->discount_code_id === null
                || $locked->discount_amount <= 0
            ) {
                throw new LogicException('Invoice ini tidak bisa diselesaikan tanpa pembayaran.');
            }

            $locked->update([
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            AuditLog::record(
                actorId: $actor->id,
                actorType: 'user',
                action: 'invoice.settled_by_discount',
                subjectType: 'invoice',
                subjectId: $locked->id,
                changes: [
                    'number' => $locked->number,
                    'discount_code' => $locked->discount_code_snapshot,
                    'discount_amount' => $locked->discount_amount,
                    'list_price' => $locked->list_price_snapshot,
                    'credit_amount' => $locked->credit_amount,
                ],
            );

            $this->activation->activate($locked->fresh());

            return $locked->fresh();
        });
    }
}
