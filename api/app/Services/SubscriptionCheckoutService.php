<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Terbitkan invoice lalu buka pembayarannya. Dipakai checkout baru dan
 * ganti metode bayar (`InvoicePaymentService`), supaya keduanya tidak
 * punya dua urutan yang berbeda.
 *
 * Tidak pernah menulis `paid` sendiri dan tidak menyentuh `subscriptions`:
 * itu tugas webhook terverifikasi, atau `ZeroAmountSettlementService` untuk
 * invoice yang jadi Rp0 karena kode diskon.
 */
class SubscriptionCheckoutService
{
    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly ZeroAmountSettlementService $settlement,
        private readonly MidtransSnapService $snap,
    ) {}

    /**
     * @return array{invoice: Invoice, snap_token: ?string, redirect_url: ?string}
     */
    public function start(User $actor, Entity $entity, Plan $plan, string $billingPeriod, ?string $discountCode): array
    {
        /*
         * Terbit dan (kalau Rp0) lunas dalam SATU transaksi, jadi kunci baris
         * kode diskon yang diambil `InvoiceService` bertahan sampai invoice
         * Rp0 sudah `paid`. Ditemukan audit keamanan 2026-12-23 lewat 6
         * request serentak: dengan dua transaksi terpisah, request kedua
         * melihat invoice pertama masih `pending` (belum `paid`), lolos
         * "sekali per entitas", dan entitas yang sama diaktifkan dua kali.
         * Snap tetap DI LUAR transaksi: panggilan jaringan tidak boleh
         * menahan kunci.
         */
        $invoice = DB::transaction(function () use ($actor, $entity, $plan, $billingPeriod, $discountCode) {
            $invoice = $this->invoices->issue($actor, $entity, $plan, $billingPeriod, $discountCode);

            return $invoice->amount === 0 ? $this->settlement->settle($invoice, $actor) : $invoice;
        });

        if ($invoice->status === 'paid') {
            return ['invoice' => $invoice, 'snap_token' => null, 'redirect_url' => null];
        }

        return $this->open($invoice);
    }

    /**
     * Terbitkan token Snap untuk invoice yang masih menunggu.
     *
     * @return array{invoice: Invoice, snap_token: string, redirect_url: string}
     */
    public function open(Invoice $invoice): array
    {
        $snap = $this->snap->token($invoice);

        // Baris `payments` dibuat SESUDAH Snap berhasil: order yang
        // tidak pernah sampai ke Midtrans tidak perlu baris pembayaran.
        // `firstOrCreate` karena token bisa diterbitkan ulang untuk order
        // yang sama selama pembeli belum memilih metode.
        Payment::firstOrCreate(
            ['gateway_order_id' => $invoice->number],
            [
                'invoice_id' => $invoice->id,
                'gateway' => 'midtrans',
                'amount' => $invoice->amount,
                'status' => 'pending',
            ],
        );

        return ['invoice' => $invoice] + $snap;
    }
}
