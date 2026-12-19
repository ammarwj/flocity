import Link from "next/link";
import { cacheLife } from "next/cache";

/**
 * Footer halaman publik. Server component murni.
 *
 * Dipasang di tiap halaman yang memakai `SiteNav`, BUKAN di root layout —
 * root layout juga membungkus dashboard entitas dan admin, yang punya
 * navigasinya sendiri dan tidak butuh tautan "Daftar" di bawahnya.
 *
 * Setiap tautan di sini menunjuk halaman yang BENAR-BENAR ada. Kolom
 * mockup yang belum punya tujuan sengaja dibuang, bukan diberi `href="#"`:
 * - "Event" — integrasi Flo Event adalah Phase 5;
 * - "Tentang", "Kebijakan Privasi", "Syarat & Ketentuan", "Panduan
 *   Profil", "Hubungi Kami" — halamannya belum ditulis;
 * - Newsletter — tidak ada backend yang menerima email itu. Formulir yang
 *   menelan alamat email tanpa menyimpannya adalah kebohongan kepada
 *   pengunjung, dan yang menyimpannya tanpa dasar adalah urusan UU PDP.
 *
 * Latar putih penuh lebar, isi dibatasi 1280px (skill design-system §4).
 * Border atas `line` adalah pemisah footer yang skill tetapkan (§5
 * "Footer"), bukan border-bottom di batas blok yang dilarang.
 */
const columns = [
  {
    title: "Jelajahi",
    links: [
      { href: "/direktori", label: "Direktori" },
      { href: "/layanan", label: "Layanan Publik" },
      { href: "/layanan/darurat", label: "Layanan Darurat" },
    ],
  },
  {
    title: "Untuk pemilik entitas",
    links: [
      { href: "/paket", label: "Paket berlangganan" },
      { href: "/daftar", label: "Buat profil gratis" },
      { href: "/masuk", label: "Masuk ke dashboard" },
      { href: "/#faq", label: "Pertanyaan umum" },
    ],
  },
] as const;

export function SiteFooter() {
  return (
    <footer className="mt-auto border-t border-fc-line bg-fc-surface">
      <div className="mx-auto flex max-w-[1280px] flex-wrap gap-12 px-16 pt-12 pb-6 max-[900px]:gap-8 max-[900px]:px-6 max-[900px]:pt-10">
        <div className="flex-[1_1_240px]">
          <Link
            href="/"
            className="inline-flex min-h-11 items-center text-[22px] font-extrabold tracking-[-0.5px] text-fc-primary"
          >
            Flo City
          </Link>
          <p className="mt-1 max-w-[32ch] text-fc-footer leading-relaxed text-fc-muted">
            Direktori digital dan pusat informasi untuk seluruh Indonesia.
          </p>
        </div>

        {columns.map((column) => (
          <nav key={column.title} aria-label={column.title} className="min-w-[180px]">
            <p className="text-fc-footer font-semibold text-fc-ink">{column.title}</p>
            <ul className="mt-1">
              {column.links.map((link) => (
                <li key={link.href}>
                  {/* `min-h-11`: line-height 2.1 × 14px = 29px, di bawah target sentuh 44px. */}
                  <Link
                    href={link.href}
                    className="inline-flex min-h-11 items-center text-fc-footer text-fc-ink-soft transition-colors hover:text-fc-primary"
                  >
                    {link.label}
                  </Link>
                </li>
              ))}
            </ul>
          </nav>
        ))}
      </div>

      <div className="border-t border-fc-line">
        <div className="mx-auto flex max-w-[1280px] flex-wrap items-center justify-between gap-2 px-16 py-5 text-fc-body-sm text-fc-muted max-[900px]:px-6">
          <span>
            © <CopyrightYear /> Flo City oleh Flobamora Technology
          </span>
          <a
            href="/sitemap.xml"
            className="inline-flex min-h-11 items-center hover:text-fc-primary"
          >
            Peta situs
          </a>
        </div>
      </div>
    </footer>
  );
}

/**
 * Tahun berjalan, dicache. `cacheComponents` Next.js 16 menolak
 * `new Date()` di luar cache saat prerender (nilainya akan membeku di
 * waktu build tanpa ada yang tahu), jadi tahun dihitung di dalam
 * `"use cache"` dengan umur harian — berganti sendiri saat tahun baru,
 * tanpa hardcode yang basi tiap Januari.
 */
async function CopyrightYear() {
  "use cache";
  cacheLife("days");
  return <>{new Date().getFullYear()}</>;
}
