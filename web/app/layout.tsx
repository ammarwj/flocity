import type { Metadata } from "next";
import { Inter } from "next/font/google";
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

export const metadata: Metadata = {
  title: {
    default: "Flo City",
    template: "%s | Flo City",
  },
  description:
    "Satu platform untuk semua informasi — bisnis, sekolah, layanan publik, dan event dari Sabang sampai Merauke.",
};

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    <html lang="id" className={`${inter.variable} h-full antialiased`}>
      <body className="flex min-h-full flex-col bg-fc-bg text-fc-ink">
        {children}
      </body>
    </html>
  );
}
