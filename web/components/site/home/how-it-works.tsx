/**
 * "Cara kerja" — tiga langkah dari daftar sampai profil tampil.
 *
 * Sengaja BUKAN tiga kartu putih seragam seperti di mockup: section di
 * atas dan di bawahnya sudah berupa kartu (entitas, kartu darurat, panel
 * fitur), dan deret kartu identik keempat adalah tanda template kit yang
 * `unslop` cari. Di sini langkah duduk langsung di latar halaman,
 * dipisah garis tipis, dan angka besarnya yang memberi ritme.
 *
 * `<ol>` membawa urutan bagi pembaca layar; angka "01/02/03" hanya
 * dekoratif (`aria-hidden`) supaya tidak dibacakan dua kali.
 *
 * Teks statis, bukan data: ini penjelasan alur produk, bukan salah satu
 * daftar yang CLAUDE.md larang di-hardcode (paket, harga, kategori, FAQ,
 * nomor darurat). Kata kerjanya mengikuti nama aksi di dashboard —
 * "Publikasikan" — supaya pengunjung mengenali tombol yang sama nanti.
 */
const steps = [
  {
    title: "Daftar akun",
    body: "Satu akun dengan email aktif cukup untuk mengelola banyak entitas sekaligus.",
  },
  {
    title: "Lengkapi profil",
    body: "Pilih kategori, isi alamat dan kontak, lalu unggah logo. Semuanya gratis.",
  },
  {
    title: "Publikasikan",
    body: "Profil muncul di direktori dan siap dibagikan lewat QR Code yang bisa dicetak.",
  },
] as const;

export function HowItWorks() {
  return (
    <section
      aria-labelledby="cara-kerja-heading"
      className="mx-auto max-w-[1280px] px-16 pb-18 max-[900px]:px-6 max-[900px]:pb-12"
    >
      <h2
        id="cara-kerja-heading"
        className="mb-8 text-fc-h2 font-bold text-fc-ink max-[900px]:text-[28px]"
      >
        Tampil di Flo City dalam tiga langkah
      </h2>

      <ol
        className="grid gap-x-10 gap-y-8"
        style={{ gridTemplateColumns: "repeat(auto-fit, minmax(260px, 1fr))" }}
      >
        {steps.map((step, index) => (
          <li key={step.title} className="border-t border-fc-line pt-6">
            <span
              aria-hidden="true"
              className="block text-[44px] leading-none font-extrabold text-fc-step tabular-nums"
            >
              {String(index + 1).padStart(2, "0")}
            </span>
            <h3 className="mt-4 text-fc-h3-card font-semibold text-fc-ink">{step.title}</h3>
            <p className="mt-2 max-w-[42ch] text-fc-body text-fc-muted">{step.body}</p>
          </li>
        ))}
      </ol>
    </section>
  );
}
