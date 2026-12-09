export { cn } from "cn"

/**
 * Harga ditulis utuh ("Rp20.000"), bukan "Rp20rb" — skill design-system
 * §2 "Harga ditulis utuh di halaman paket dan transaksi". `IDR` tanpa
 * desimal: rupiah penuh BIGINT di database (konvensi ERD), tidak pernah
 * sen.
 */
export function formatRupiah(amount: number): string {
  return new Intl.NumberFormat("id-ID", {
    style: "currency",
    currency: "IDR",
    maximumFractionDigits: 0,
  })
    .format(amount)
    .replace(/[\s ]/g, "")
}
