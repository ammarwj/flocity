import type { Metadata } from "next";
import { Inter } from "next/font/google";
import { Toaster } from "@/components/ui/sonner";
import { BackToTop } from "@/components/site/back-to-top";
import "./globals.css";

/**
 * Inter adalah satu-satunya typeface Flo City (skill design-system §2).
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
    "NEXT_PUBLIC_WEB_BASE_URL belum di-set — lihat web/.env.example."
  );
}

export const metadata: Metadata = {
  metadataBase: new URL(baseUrl),
  title: {
    default: "Flo City",
    template: "%s | Flo City",
  },
  description:
    "Satu platform untuk semua informasi — bisnis, sekolah, layanan publik, dan event dari Sabang sampai Merauke.",
};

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
