/**
 * SEMENTARA — pindah ke API saat endpoint tersedia.
 *
 * CLAUDE.md "UI & design system": daftar paket, harga, kategori, FAQ, dan
 * entitas contoh TIDAK boleh hardcode di produksi (PRD §2.2 aturan 4, §5.2,
 * §8.7). Isi di file ini meniru `referensi/landing-page.html` (mockup statis yang
 * disetujui) hanya supaya halaman beranda punya konten sebelum backend
 * paket ada.
 *
 * Kategori beranda SUDAH dipindah ke `GET /api/categories` lewat
 * `lib/api/categories.ts` + `components/site/category-grid.tsx` — jangan
 * tambah lagi daftar kategori hardcode di sini atau di komponen lain.
 *
 * Yang masih sementara di sini:
 * - floatingEntities / mapPins → ilustrasi dekoratif peta hero (posisi &
 *   warna titik), bukan data entitas sungguhan yang dibaca dari direktori.
 *   Entitas pilihan/unggulan beneran menyusul saat endpoint "featured"
 *   direktori ada.
 * - plans → GET paket aktif dengan harga & fitur (PRD §2.2 aturan 4)
 *
 * Jangan menambah konstanta hardcode baru di komponen lain — tambahkan di
 * sini, lalu tandai bagian mana yang menggantikannya nanti.
 */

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
