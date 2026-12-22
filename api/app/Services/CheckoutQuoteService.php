<?php

namespace App\Services;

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
 *    (`available = false`, checkout 422). Tidak ada saldo, tidak ada
 *    aktivasi tanpa pembayaran: paket tetap aktif hanya karena webhook.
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
 */
class CheckoutQuoteService
{
    public const PERIODS = ['monthly', 'yearly'];

    /**
     * @return array{plan: Plan, billing_period: string, list_price: int, credit_amount: int, credit_description: ?string, amount_due: int, is_upgrade: bool, available: bool}
     */
    public function quote(Entity $entity, Plan $plan, string $billingPeriod): array
    {
        return $this->build($plan, $billingPeriod, $this->currentSubscription($entity));
    }

    /**
     * Semua kombinasi paket aktif berbayar x periode berharga, untuk
     * halaman langganan dan checkout.
     *
     * @return list<array{plan: Plan, billing_period: string, list_price: int, credit_amount: int, credit_description: ?string, amount_due: int, is_upgrade: bool, available: bool}>
     */
    public function quotesFor(Entity $entity): array
    {
        $subscription = $this->currentSubscription($entity);

        $quotes = [];
        foreach (Plan::active()->orderBy('sort_order')->orderBy('id')->get() as $plan) {
            foreach (self::PERIODS as $period) {
                if ($plan->priceFor($period) > 0) {
                    $quotes[] = $this->build($plan, $period, $subscription);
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
     * @return array{plan: Plan, billing_period: string, list_price: int, credit_amount: int, credit_description: ?string, amount_due: int, is_upgrade: bool, available: bool}
     */
    private function build(Plan $plan, string $billingPeriod, ?Subscription $subscription): array
    {
        $listPrice = $plan->priceFor($billingPeriod);
        $isUpgrade = $this->isUpgrade($plan, $subscription);

        [$credit, $description] = $isUpgrade ? $this->credit($subscription) : [0, null];
        $amountDue = $listPrice - $credit;

        return [
            'plan' => $plan,
            'billing_period' => $billingPeriod,
            'list_price' => $listPrice,
            'credit_amount' => $credit,
            'credit_description' => $description,
            'amount_due' => max(0, $amountDue),
            'is_upgrade' => $isUpgrade,
            'available' => $listPrice > 0 && $amountDue > 0,
        ];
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
