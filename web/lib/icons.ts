import * as LucideIcons from "lucide-react";
import { HelpCircleIcon, type LucideIcon } from "lucide-react";

/**
 * Memetakan string ikon bebas (`public_service_categories.icon`, diatur
 * admin lewat dashboard — PRD §5.2/§8.7) ke komponen lucide-react, TANPA
 * daftar kategori hardcode (CLAUDE.md "daftar kategori ... tidak
 * hardcode"). Ini konversi nama-ikon → komponen, bukan nama-kategori →
 * tampilan — kategori baru yang admin tambahkan lewat dashboard langsung
 * mendapat ikonnya selama nilainya nama ikon lucide yang valid (kebab-case,
 * mis. "ambulance", "alert-triangle").
 *
 * Nama tak dikenal (admin mengetik salah, atau ikon belum ada di versi
 * lucide-react terpasang) jatuh ke `HelpCircleIcon` — bukan melempar.
 */
function toPascalCase(kebab: string): string {
  return kebab
    .split("-")
    .filter(Boolean)
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
    .join("");
}

/**
 * Pemanggil menyimpan hasilnya ke variabel berkapital (`const Icon =
 * resolveIcon(...)`) lalu merender `<Icon />` — pola registry-ikon
 * lintas-kode yang wajar untuk nama ikon yang datang dari data (bukan
 * komponen baru yang benar-benar dibuat ulang tiap render; `resolveIcon`
 * hanya MENCARI referensi komponen lucide-react yang sudah ada dan
 * stabil). `react-hooks/static-components` tidak bisa membedakan ini
 * dari pembuatan komponen sungguhan, jadi pemanggil menonaktifkan aturan
 * itu baris per baris dengan alasan yang sama ini.
 */
export function resolveIcon(name: string | null | undefined): LucideIcon {
  return findIcon(name) ?? HelpCircleIcon;
}

/**
 * Seperti `resolveIcon`, tetapi nama kosong atau tak dikenal menghasilkan
 * `null`, bukan tanda tanya. Untuk ikon yang sifatnya hiasan (tile kategori
 * beranda): tanda tanya di halaman publik terlihat seperti halaman rusak,
 * tile tanpa ikon tidak.
 */
export function findIcon(name: string | null | undefined): LucideIcon | null {
  if (!name) return null;

  const exportName = `${toPascalCase(name)}Icon`;
  return (LucideIcons as unknown as Record<string, LucideIcon | undefined>)[exportName] ?? null;
}
