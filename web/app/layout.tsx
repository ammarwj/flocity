import type { Metadata } from "next";
import { Inter } from "next/font/google";
import { Toaster } from "@/components/ui/sonner";
import { BackToTop } from "@/components/site/back-to-top";
import { getSiteBranding } from "@/lib/api/site-branding";
import "./globals.css";

/**
 * Inter adalah satu-satunya typeface Flocity (skill design-system §2).
 * Bobot yang dipakai: 400 (body), 500 (nav/tag), 600 (judul kartu, tombol),
 * 700 (H2, eyebrow), 800 (display hero, angka statistik).
 */
const inter = Inter({
  variable: "--font-sans",
  subsets: ["latin"],
  weight: ["400", "500", "600", "700", "800"],
  display: "swap",
});

/**
 * `metadataBase` membuat Next.js mengubah path relatif di `alternates`
 * dan `openGraph` jadi URL absolut sendiri. Tanpa ini, canonical terbit
 * sebagai `/kategori/slug` — path relatif yang tidak berguna sebagai
 * canonical, sementara og:url harus absolut atau diabaikan crawler.
 *
 * Diambil dari env, BUKAN hardcode `https://flocity.id`. Base URL yang
 * ter-commit berarti staging menerbitkan canonical dan og:url yang
 * menunjuk production — crawler akan mengindeks production dari halaman
 * staging, dan itu baru terlihat sesudah deploy.
 */
const baseUrl = process.env.NEXT_PUBLIC_WEB_BASE_URL;

if (!baseUrl) {
  throw new Error(
    "NEXT_PUBLIC_WEB_BASE_URL belum di-set: lihat web/.env.example."
  );
}

const metadataBase = new URL(baseUrl);

/**
 * Favicon dari `/admin/pengaturan`, atau `public/favicon.ico` bawaan.
 *
 * Bawaannya SENGAJA di `public/`, bukan `app/favicon.ico`: berkas
 * metadata di `app/` menang atas `icons` di sini, jadi favicon unggahan
 * super admin tidak akan pernah terpasang selama berkas itu ada di sana.
 */
export async function generateMetadata(): Promise<Metadata> {
  const { favicon } = await getSiteBranding();
  const icon = favicon?.url ?? "/favicon.ico";

  return {
    metadataBase,
    title: {
      default: "Flocity",
      template: "%s | Flocity",
    },
    description:
      "Satu platform untuk semua informasi: bisnis, sekolah, layanan publik, dan event dari Sabang sampai Merauke.",
    icons: { icon: favicon ? { url: icon, type: "image/webp" } : icon },
  };
}

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    // `data-scroll-behavior="smooth"`: Next.js 16 tidak lagi mematikan
    // smooth scroll saat pindah route kecuali atribut ini ada. Tanpanya,
    // setiap navigasi antarhalaman ikut menggulir pelan ke atas; dengannya
    // hanya lompatan ke anchor di halaman yang sama yang halus.
    <html
      lang="id"
      data-scroll-behavior="smooth"
      className={`${inter.variable} h-full antialiased`}
    >
      <body className="flex min-h-full flex-col bg-fc-bg text-fc-ink">
        {children}
        {/* Toast di kanan ATAS: kanan bawah ditempati tombol kembali ke
            atas, dan toast yang menimpanya menyembunyikan tombol itu. */}
        <Toaster position="top-right" />
        {/* Sekali untuk seluruh situs: tombol hanya muncul sesudah gulir
            lebih dari satu tinggi layar, jadi halaman pendek tidak pernah
            menampilkannya. */}
        <BackToTop />
      </body>
    </html>
  );
}
