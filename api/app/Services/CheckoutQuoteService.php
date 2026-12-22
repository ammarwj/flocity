<?php

namespace App\Services;

use App\Models\DiscountCode;
use App\Models\Entity;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Subscription;

/**
 * SATU-SATUNYA penjawab "berapa yang harus dibayar entitas ini untuk paket
 * dan periode itu", dipakai `InvoiceService::issue()` (yang menagih) dan
 * `GET /api/entities/{ulid}/checkout-quotes` (yang menampilkan). Dua
 * pembaca, satu rumus, supaya angka di layar sama persis dengan angka di
 * tagihan.
 *
 * Upgrade prorata, keputusan user 2026-12-23 (mengganti "tanpa
 * proration" 2026-12-09 poin 3):
 *
 * 1. Kredit = nominal yang DIBAYAR untuk periode berjalan x sisa waktu /
 *    panjang periode. Dari `subscriptions.source_invoice_id`, bukan dari
 *    harga paket hari ini: perubahan harga oleh admin tidak boleh
 *    mengubah nilai yang sudah dibayar pembeli.
 * 2. Kredit >= harga tujuan: kombinasi itu TIDAK ditawarkan
 *    (`available = false`, checkout 422). Tidak ada saldo: kredit saja
 *    tidak pernah menghasilkan tagihan Rp0.
 * 3. Paket baru berlaku periode penuh sejak tanggal bayar; itu tetap
 *    tugas `SubscriptionActivationService`, file ini tidak menyentuhnya.
 *
 * Kredit HANYA untuk upgrade: paket berbeda yang harganya, pada periode
 * langganan sekarang, lebih tinggi. Perbandingan sama dengan gerbang
 * downgrade di `SubscriptionChangeService` (`Plan::priceFor`, nominal,
 * bukan nama atau `sort_order`). Perpanjangan paket yang sama tidak diberi
 * kredit, perilakunya tidak berubah.
 *
 * Pembulatan ke bawah ke rupiah penuh: selisih di bawah Rp1 tidak boleh
 * membuat kredit melebihi nilai yang benar-benar tersisa.
 *
 * Kode diskon (keputusan user 2026-12-23): potongan dihitung dari HARGA
 * NORMAL (persen dibulatkan ke bawah, nominal apa adanya), lalu kredit
 * dipotong. Potongan dibatasi sisa sesudah kredit, supaya rincian di
 * invoice selalu pas: harga - kredit - diskon = yang dibayar. Aturan
 * kredit di poin 2 TIDAK berubah oleh diskon: kombinasi yang tertutup
 * kredit tetap tidak ditawarkan. Tagihan yang jadi Rp0 karena diskon
 * (`requires_payment = false`) diselesaikan tanpa Midtrans oleh
 * `ZeroAmountSettlementService`. Siapa yang boleh memakai kode dijawab
 * `DiscountCodeResolver`, bukan di sini.
 */
class CheckoutQuoteService
{
    public const PERIODS = ['monthly', 'yearly'];

    public function __construct(private readonly DiscountCodeResolver $discounts) {}

    /**
     * @return array{plan: Plan, billing_period: string, list_price: int, credit_amount: int, credit_description: ?string, discount_amount: int, discount_error: ?string, amount_due: int, is_upgrade: bool, available: bool, requires_payment: bool}
     */
    public function quote(Entity $entity, Plan $plan, string $billingPeriod, ?DiscountCode $discount = null): array
    {
        return $this->build($plan, $billingPeriod, $this->currentSubscription($entity), $discount);
    }

    /**
     * Semua kombinasi paket aktif berbayar x periode berharga, untuk
     * halaman langganan dan checkout.
     *
     * @return list<array{plan: Plan, billing_period: string, list_price: int, credit_amount: int, credit_description: ?string, discount_amount: int, discount_error: ?string, amount_due: int, is_upgrade: bool, available: bool, requires_payment: bool}>
     */
    public function quotesFor(Entity $entity, ?DiscountCode $discount = null): array
    {
        $subscription = $this->currentSubscription($entity);

        $quotes = [];
        foreach (Plan::active()->orderBy('sort_order')->orderBy('id')->get() as $plan) {
            foreach (self::PERIODS as $period) {
                if ($plan->priceFor($period) > 0) {
                    $quotes[] = $this->build($plan, $period, $subscription, $discount);
                }
            }
        }

        return $quotes;
    }

    private function currentSubscription(Entity $entity): ?Subscription
    {
        return Subscription::where('entity_id', $entity->id)
            ->whereIn('status', ['active', 'grace'])
            ->with(['plan', 'sourceInvoice'])
            ->first();
    }

    /**
     * @return array{plan: Plan, billing_period: string, list_price: int, credit_amount: int, credit_description: ?string, discount_amount: int, discount_error: ?string, amount_due: int, is_upgrade: bool, available: bool, requires_payment: bool}
     */
    private function build(Plan $plan, string $billingPeriod, ?Subscription $subscription, ?DiscountCode $discount): array
    {
        $listPrice = $plan->priceFor($billingPeriod);
        $isUpgrade = $this->isUpgrade($plan, $subscription);

        [$credit, $description] = $isUpgrade ? $this->credit($subscription) : [0, null];
        $afterCredit = $listPrice - $credit;
        $available = $listPrice > 0 && $afterCredit > 0;

        [$discountAmount, $discountError] = $discount !== null && $available
            ? $this->discount($discount, $plan, $billingPeriod, $listPrice, $afterCredit)
            : [0, null];

        $amountDue = max(0, $afterCredit - $discountAmount);

        return [
            'plan' => $plan,
            'billing_period' => $billingPeriod,
            'list_price' => $listPrice,
            'credit_amount' => $credit,
            'credit_description' => $description,
            'discount_amount' => $discountAmount,
            'discount_error' => $discountError,
            'amount_due' => $amountDue,
            'is_upgrade' => $isUpgrade,
            'available' => $available,
            'requires_payment' => $amountDue > 0,
        ];
    }

    /**
     * @return array{0: int, 1: ?string}
     */
    private function discount(DiscountCode $discount, Plan $plan, string $billingPeriod, int $listPrice, int $afterCredit): array
    {
        $reason = $this->discounts->inapplicableReason($discount, $plan, $billingPeriod);
        if ($reason !== null) {
            return [0, $reason];
        }

        $raw = $discount->type === 'percent'
            ? intdiv($listPrice * $discount->value, 100)
            : $discount->value;

        $amount = min($raw, $afterCredit);
        if ($amount <= 0) {
            return [0, 'Kode diskon ini tidak mengurangi harga paket tersebut.'];
        }

        return [$amount, null];
    }

    /**
     * Tanpa langganan berbayar (paket default), setiap paket berbayar
     * adalah peningkatan, sama dengan perilaku halaman langganan
     * sebelumnya.
     */
    private function isUpgrade(Plan $plan, ?Subscription $subscription): bool
    {
        if ($subscription === null || $subscription->plan === null) {
            return $plan->priceFor('monthly') > 0;
        }

        if ($plan->id === $subscription->plan_id) {
            return false;
        }

        $period = $subscription->billing_period;

        return $plan->priceFor($period) > $subscription->plan->priceFor($period);
    }

    /**
     * @return array{0: int, 1: ?string}
     */
    private function credit(?Subscription $subscription): array
    {
        if ($subscription === null || $subscription->status !== 'active') {
            return [0, null];
        }

        $invoice = $subscription->sourceInvoice;
        if (! $invoice instanceof Invoice || $invoice->status !== 'paid' || $invoice->amount <= 0) {
            return [0, null];
        }

        $start = $subscription->started_at;
        $end = $subscription->ends_at;
        $now = now();

        if ($start === null || $end === null || $end->lessThanOrEqualTo($now) || $end->lessThanOrEqualTo($start)) {
            return [0, null];
        }

        $periodSeconds = $end->getTimestamp() - $start->getTimestamp();
        $remainingSeconds = min($periodSeconds, $end->getTimestamp() - $now->getTimestamp());

        $credit = intdiv($invoice->amount * $remainingSeconds, $periodSeconds);
        if ($credit <= 0) {
            return [0, null];
        }

        $remainingDays = intdiv($remainingSeconds, 86400);
        $totalDays = (int) round($periodSeconds / 86400);
        $periodLabel = $invoice->billing_period_snapshot === 'yearly' ? 'tahunan' : 'bulanan';

        return [
            $credit,
            "Sisa paket {$invoice->plan_name_snapshot} {$periodLabel}, {$remainingDays} dari {$totalDays} hari",
        ];
    }
}
