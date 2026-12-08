/**
 * SEMENTARA — pindah ke API saat endpoint tersedia.
 *
 * CLAUDE.md "UI & design system": daftar paket, harga, kategori, FAQ, dan
 * entitas contoh TIDAK boleh hardcode di produksi (PRD §2.2 aturan 4, §5.2,
 * §8.7). Isi di file ini meniru `referensi/landing-page.html` (mockup statis yang
 * disetujui) hanya supaya halaman beranda punya konten sebelum backend
 * kategori/paket/direktori ada.
 *
 * Saat API tersedia:
 * - categories  → GET kategori dinamis (termasuk tint per baris, PRD §5.2)
 * - plans       → GET paket aktif dengan harga & fitur (PRD §2.2 aturan 4)
 * - featuredEntities / floatingEntities → GET direktori/entitas unggulan
 *
 * Jangan menambah konstanta hardcode baru di komponen lain — tambahkan di
 * sini, lalu tandai bagian mana yang menggantikannya nanti.
 */

export type TempCategory = {
  name: string;
  tint: string; // dari skill design-system §1, akan datang dari kolom DB kategori
  textOnTint: "white" | "ink";
  featured?: boolean;
};

export const tempCategories: TempCategory[] = [
  { name: "Bisnis & UMKM", tint: "#004AAD", textOnTint: "white", featured: true },
  { name: "Pendidikan", tint: "#E3F1FF", textOnTint: "ink" },
  { name: "Kesehatan", tint: "#FDE8EC", textOnTint: "ink" },
  { name: "Pariwisata", tint: "#DDF3E6", textOnTint: "ink" },
  { name: "Olahraga", tint: "#FFF1D2", textOnTint: "ink" },
  { name: "Perusahaan", tint: "#EAE4FA", textOnTint: "ink" },
  { name: "Organisasi & Komunitas", tint: "#DDF3E6", textOnTint: "ink" },
  { name: "Pemerintahan", tint: "#E3F1FF", textOnTint: "ink" },
  { name: "Yayasan & Sosial", tint: "#FDE8EC", textOnTint: "ink" },
  { name: "Lainnya", tint: "#E3EDFA", textOnTint: "ink" },
];

export type TempFloatingEntity = {
  name: string;
  place: string;
  dotColor: string;
  position: { top?: string; bottom?: string; left?: string; right?: string };
};

/** Posisi persentase mengikuti referensi/landing-page.html, relatif ke bungkus peta. */
export const tempFloatingEntities: TempFloatingEntity[] = [
  {
    name: "Warung Sate Medan",
    place: "Medan, Sumut",
    dotColor: "#F0A500",
    position: { left: "1%", top: "24%" },
  },
  {
    name: "SMA Negeri Pontianak",
    place: "Kalimantan Barat",
    dotColor: "#3B82F6",
    position: { left: "24%", top: "2%" },
  },
  {
    name: "Wisata Raja Ampat",
    place: "Papua Barat Daya",
    dotColor: "#2FA66A",
    position: { right: "3%", top: "8%" },
  },
  {
    name: "Kopi Nusantara",
    place: "Kupang, NTT",
    dotColor: "#8B5CF6",
    position: { left: "56%", top: "72%" },
  },
];

export const tempMapPins = [
  { cx: 140, cy: 97 },
  { cx: 416, cy: 429 },
  { cx: 500, cy: 219 },
  { cx: 842, cy: 392 },
  { cx: 984, cy: 565 },
  { cx: 1218, cy: 238 },
];

export const tempTrustRow = [
  "Profil dasar gratis",
  "Data terverifikasi",
  "Cakupan seluruh Indonesia",
  "Ramah ponsel",
];
