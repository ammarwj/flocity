import { formatRupiah } from "@/lib/utils";

/**
 * Hemat bayar tahunan dibanding 12x bulanan, dihitung dari DUA harga paket
 * itu sendiri. Bukan konstanta: paket dan harganya dikelola admin tanpa
 * deploy (CLAUDE.md "tidak ada nama paket di dalam kode"), jadi "2 bulan
 * gratis" yang ditulis langsung akan salah begitu harga tahunan diubah.
 *
 * Ini aritmetika tampilan, bukan aturan bisnis: tidak memutuskan akses
 * atau nominal tagihan (nominal invoice tetap snapshot dari server).
 *
 * `freeMonths` hanya diisi kalau hematnya tepat kelipatan harga bulanan.
 * Harga ganjil (mis. tahunan Rp210.000 untuk bulanan Rp20.000) tetap
 * mendapat "hemat Rp30.000", tanpa klaim "N bulan gratis" yang
 * tidak benar.
 */
export function yearlySaving(
  monthly: number,
  yearly: number | null,
): { amount: number; freeMonths: number | null } | null {
  if (yearly === null || yearly <= 0 || monthly <= 0) return null;

  const amount = monthly * 12 - yearly;
  if (amount <= 0) return null;

  return { amount, freeMonths: amount % monthly === 0 ? amount / monthly : null };
}

/** "hemat Rp40.000 (2 bulan gratis)", "hemat Rp30.000", atau null. */
export function yearlySavingText(monthly: number, yearly: number | null): string | null {
  const saving = yearlySaving(monthly, yearly);
  if (!saving) return null;

  const base = `hemat ${formatRupiah(saving.amount)}`;
  return saving.freeMonths ? `${base} (${saving.freeMonths} bulan gratis)` : base;
}
