<?php

namespace App\Services;

use App\Models\DiscountCode;
use App\Models\Entity;
use App\Models\Invoice;
use App\Models\Plan;
use Illuminate\Validation\ValidationException;

/**
 * Menjawab "boleh kode ini dipakai entitas ini?" (keputusan user
 * 2026-12-23): aktif, dalam masa berlaku, kuota belum habis, dan belum
 * pernah dipakai entitas ini. Dipakai `CheckoutQuoteService` (layar) dan
 * `InvoiceService` (tagihan), jadi aturan yang dilihat pembeli sama dengan
 * yang menagihnya.
 *
 * "Terpakai" = invoice ber-kode ini yang LUNAS, atau yang masih menunggu
 * dan belum jatuh tempo. Invoice menunggu menahan satu kuota selama
 * jendela bayarnya, supaya kode berkuota 10 tidak lunas 30 kali karena 30
 * orang membuka Snap bersamaan. Sesudah jatuh tempo kuotanya kembali.
 * Kuota dihitung per ENTITAS (sekali per entitas), jadi entitas yang
 * mencoba ulang checkout tidak menghabiskan dua kuota.
 *
 * Pesan untuk kode yang tidak ada, dimatikan, belum mulai, atau sudah
 * berakhir SAMA, supaya endpoint ini tidak jadi alat menebak kode mana
 * yang pernah ada.
 */
class DiscountCodeResolver
{
    public const FIELD = 'discount_code';

    private const NOT_FOUND = 'Kode diskon tidak ditemukan atau sudah tidak berlaku.';

    /**
     * @param  bool  $lock  `true` di jalur penerbitan invoice (di dalam
     *                      transaksi): baris kode dikunci supaya dua checkout
     *                      bersamaan tidak sama-sama lolos kuota terakhir.
     *
     * @throws ValidationException
     */
    public function resolve(string $rawCode, Entity $entity, bool $lock = false): DiscountCode
    {
        $code = DiscountCode::normalize($rawCode);

        if ($code === '' || strlen($code) > 32) {
            throw $this->fail(self::NOT_FOUND);
        }

        $query = DiscountCode::where('code', $code)->with('plans:id,name');
        $discount = ($lock ? $query->lockForUpdate() : $query)->first();

        $now = now();
        if (
            $discount === null
            || ! $discount->is_active
            || ($discount->starts_at !== null && $discount->starts_at->greaterThan($now))
            || ($discount->ends_at !== null && $discount->ends_at->lessThanOrEqualTo($now))
        ) {
            throw $this->fail(self::NOT_FOUND);
        }

        $usedByEntity = Invoice::where('discount_code_id', $discount->id)
            ->where('entity_id', $entity->id)
            ->where('status', 'paid')
            ->exists();
        if ($usedByEntity) {
            throw $this->fail('Kode diskon ini sudah pernah dipakai untuk entitas ini.');
        }

        if ($discount->max_redemptions !== null) {
            $taken = $this->redemptionsHeld($discount, exceptEntityId: $entity->id);
            if ($taken >= $discount->max_redemptions) {
                throw $this->fail('Kuota kode diskon ini sudah habis.');
            }
        }

        return $discount;
    }

    /**
     * Kenapa kode ini tidak berlaku untuk paket x periode itu; `null` kalau
     * berlaku. Bukan exception: satu kode bisa berlaku untuk sebagian
     * pilihan di halaman langganan dan tidak untuk yang lain.
     */
    public function inapplicableReason(DiscountCode $discount, Plan $plan, string $billingPeriod): ?string
    {
        if ($discount->billing_period !== null && $discount->billing_period !== $billingPeriod) {
            return $discount->billing_period === 'yearly'
                ? 'Kode diskon ini hanya berlaku untuk periode tahunan.'
                : 'Kode diskon ini hanya berlaku untuk periode bulanan.';
        }

        if ($discount->plans->isNotEmpty() && ! $discount->plans->contains('id', $plan->id)) {
            return "Kode diskon ini tidak berlaku untuk paket {$plan->name}.";
        }

        return null;
    }

    /**
     * Jumlah entitas yang sudah memakai (lunas) atau sedang menahan
     * (menunggu, belum jatuh tempo) kode ini.
     */
    public function redemptionsHeld(DiscountCode $discount, ?int $exceptEntityId = null): int
    {
        return Invoice::where('discount_code_id', $discount->id)
            ->when($exceptEntityId !== null, fn ($q) => $q->where('entity_id', '!=', $exceptEntityId))
            ->where(fn ($q) => $q->where('status', 'paid')
                ->orWhere(fn ($q) => $q->where('status', 'pending')->where('due_at', '>', now())))
            ->distinct()
            ->count('entity_id');
    }

    private function fail(string $message): ValidationException
    {
        return ValidationException::withMessages([self::FIELD => $message]);
    }
}
