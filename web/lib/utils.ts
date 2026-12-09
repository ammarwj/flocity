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

/**
 * Tanggal panjang Indonesia ("10 Desember 2026") — dipakai di langganan,
 * invoice, dan riwayat (Phase 2 Tahap 8), di mana tanggal berarti
 * konsekuensi nyata (kapan akses berakhir, kapan paket turun) dan wajib
 * tidak ambigu. `null`/`undefined` membalas "—", bukan string kosong,
 * supaya kolom tabel tidak collapse.
 */
export function formatTanggal(value: string | null | undefined): string {
  if (!value) return "—"
  return new Intl.DateTimeFormat("id-ID", {
    day: "numeric",
    month: "long",
    year: "numeric",
  }).format(new Date(value))
}
