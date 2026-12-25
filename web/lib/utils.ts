export { cn } from "@/lib/cn"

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
  if (!value) return "-"
  return new Intl.DateTimeFormat("id-ID", {
    day: "numeric",
    month: "long",
    year: "numeric",
    timeZone: DISPLAY_TIME_ZONE,
  }).format(new Date(value))
}

/** Bentuk ringkas `formatTanggal` untuk sel tabel: "10 Des 2026". */
export function formatTanggalRingkas(value: string | null | undefined): string {
  if (!value) return "-"
  return new Intl.DateTimeFormat("id-ID", {
    day: "numeric",
    month: "short",
    year: "numeric",
    timeZone: DISPLAY_TIME_ZONE,
  }).format(new Date(value))
}

/**
 * Zona waktu tampilan untuk SEMUA tanggal di web. Format tanggal tanpa
 * `timeZone` ditolak `tests/display-time-zone.test.ts`. Ditulis
 * eksplisit karena server Next.js di VPS biasanya UTC, dan waktu kiriman
 * yang tampil 7 jam lebih awal dari jam warga mengirim lebih buruk dari
 * tidak ada jamnya. Zona yang
 * tetap juga membuat hasil server dan klien sama saat hidrasi.
 */
export const DISPLAY_TIME_ZONE = "Asia/Jakarta";

export function formatTanggalWaktu(value: string | null | undefined): string {
  if (!value) return "-"
  return new Intl.DateTimeFormat("id-ID", {
    day: "numeric",
    month: "long",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
    // Detik ikut dicetak: kiriman yang masuk dalam menit yang sama tidak
    // punya isi di daftar (sengaja), jadi waktu adalah satu-satunya
    // pembedanya.
    second: "2-digit",
    timeZone: DISPLAY_TIME_ZONE,
    timeZoneName: "short",
  }).format(new Date(value))
}

/** Bentuk ringkas `formatTanggalWaktu` untuk sel tabel sempit: "23 Des 2026 05.37 WIB". */
export function formatTanggalWaktuRingkas(value: string | null | undefined): string {
  if (!value) return "-"
  return new Intl.DateTimeFormat("id-ID", {
    day: "numeric",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
    timeZone: DISPLAY_TIME_ZONE,
    timeZoneName: "short",
  }).format(new Date(value))
}
