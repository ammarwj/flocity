import {
  ChartColumnIcon,
  ImagesIcon,
  LayoutListIcon,
  QrCodeIcon,
  StoreIcon,
  UsersIcon,
} from "lucide-react";

/**
 * "Untuk pemilik entitas" — enam hal yang didapat pengelola.
 *
 * Satu panel putih berisi grid, BUKAN enam kartu berbayangan: pola
 * "tile utama radius panel + grid tertutup" yang sama dengan perbaikan
 * `unslop` di dashboard Phase 1. Enam kartu identik berderet adalah
 * tanda paling mudah dikenali dari halaman hasil-AI.
 *
 * Copy disusun terhadap perilaku yang SUDAH ADA, bukan mockup:
 * - mockup menulis "Undang admin dan editor" — role entitas sekarang
 *   `owner`/`operator` dengan izin per-anggota (CLAUDE.md, keputusan
 *   2026-12-08), dan "admin" sengaja tidak dipakai di sumbu entitas;
 * - statistik dan katalog bergantung paket. Kalimat pembuka section
 *   mengatakannya terang-terangan, supaya halaman ini tidak menjanjikan
 *   fitur berbayar sebagai gratis. Batas per paket TIDAK disebut di sini
 *   (angka itu milik `plan_features`, dibaca section Paket di bawah).
 *
 * Tint kotak ikon: enam tint fitur dari skill design-system §1, berulang
 * berurutan — token, bukan hex lepas.
 */
const features = [
  {
    icon: StoreIcon,
    tint: "bg-fc-icon-tint-1",
    title: "Profil yang lengkap",
    body: "Alamat, kontak, jam operasional, dan media sosial dalam satu halaman.",
  },
  {
    icon: ImagesIcon,
    tint: "bg-fc-icon-tint-2",
    title: "Galeri dan katalog",
    body: "Tampilkan foto tempat, produk, dan layanan yang Anda tawarkan.",
  },
  {
    icon: QrCodeIcon,
    tint: "bg-fc-icon-tint-3",
    title: "QR Code siap cetak",
    body: "Tetap mengarah ke profil yang benar walau nama profil berubah.",
  },
  {
    icon: ChartColumnIcon,
    tint: "bg-fc-icon-tint-4",
    title: "Statistik kunjungan",
    body: "Lihat jumlah kunjungan serta klik WhatsApp, telepon, dan lokasi.",
  },
  {
    icon: LayoutListIcon,
    tint: "bg-fc-icon-tint-5",
    title: "Banyak entitas, satu akun",
    body: "Kelola usaha, sekolah, dan komunitas Anda tanpa masuk ulang.",
  },
  {
    icon: UsersIcon,
    tint: "bg-fc-icon-tint-6",
    title: "Tim pengelola",
    body: "Undang operator dan tentukan apa saja yang boleh mereka ubah.",
  },
] as const;

export function OwnerFeatures() {
  return (
    <section
      aria-labelledby="fitur-heading"
      className="mx-auto max-w-[1280px] px-16 pb-18 max-[900px]:px-6 max-[900px]:pb-12"
    >
      <p className="text-fc-eyebrow font-bold tracking-[1.4px] text-fc-primary uppercase">
        Untuk pemilik entitas
      </p>
      <h2
        id="fitur-heading"
        className="mt-1 text-fc-h2 font-bold text-fc-ink max-[900px]:text-[28px]"
      >
        Semua yang Anda perlukan untuk dikenal
      </h2>
      <p className="mt-3 max-w-[70ch] text-fc-body text-fc-muted">
        Profil dasar dan QR Code gratis selamanya. Galeri, katalog, dan statistik mengikuti paket
        yang Anda pilih.
      </p>

      <div className="mt-8 rounded-panel bg-fc-surface p-10 shadow-fc-card max-[900px]:p-6">
        <ul
          className="grid gap-x-10 gap-y-9"
          style={{ gridTemplateColumns: "repeat(auto-fit, minmax(280px, 1fr))" }}
        >
          {features.map((feature) => (
            <li key={feature.title} className="flex gap-4">
              <span
                aria-hidden="true"
                className={`flex size-12 shrink-0 items-center justify-center rounded-icon text-fc-ink ${feature.tint}`}
              >
                <feature.icon className="size-5" />
              </span>
              <div>
                <h3 className="text-fc-h3-card font-semibold text-fc-ink">{feature.title}</h3>
                <p className="mt-1 text-fc-body text-fc-muted">{feature.body}</p>
              </div>
            </li>
          ))}
        </ul>
      </div>
    </section>
  );
}
