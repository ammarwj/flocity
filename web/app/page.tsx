import type { Metadata } from "next";
import { SiteNav } from "@/components/site/site-nav";
import { HeroReveal } from "@/components/site/reveal";
import { HeroSearchBar } from "@/components/site/hero-search-bar";
import { HeroMap } from "@/components/site/hero-map";
import { HERO_UP_DELAYS } from "@/lib/motion";
import { tempTrustRow } from "@/lib/temp-landing-data";

export const metadata: Metadata = {
  title: "Flo City — Satu Platform, Semua Informasi",
  description:
    "Cari bisnis, sekolah, klub, dan layanan publik dari Sabang sampai Merauke. Flo City adalah direktori digital dan pusat informasi nasional.",
  alternates: { canonical: "/" },
  openGraph: {
    title: "Flo City — Satu Platform, Semua Informasi",
    description:
      "Cari bisnis, sekolah, klub, dan layanan publik dari Sabang sampai Merauke.",
    url: "https://flocity.id",
    siteName: "Flo City",
    locale: "id_ID",
    type: "website",
  },
};

/**
 * Beranda. Server-rendered (PRD §11.3, §19 poin 4) — hanya tiga komponen
 * kecil berjalan di client: bar pencarian (state input), peta (animasi
 * Motion), dan pembungkus reveal hero. Judul, lead, dan markup sekitarnya
 * tetap HTML dari server.
 *
 * Bagian ini membuktikan hero referensi/landing-page.html saja (judul, lead, bar
 * pencarian, peta, kartu lokasi, baris kepercayaan) — kategori, paket, FAQ,
 * dan section lain BELUM diport, menyusul saat API kategori/paket siap.
 */
export default function Home() {
  return (
    <div className="flex-1">
      {/* Blok hero berlatar bg-hero yang bersambung ke bg halaman lewat
          gradient (skill design-system §1: dua gradient yang diizinkan,
          ini salah satunya — bukan border-bottom). */}
      <div
        className="relative"
        style={{
          background:
            "linear-gradient(180deg, #E9F1FB 0%, #E9F1FB 72%, #F4F8FC 100%)",
        }}
      >
        <SiteNav />

        <div className="relative z-[3] px-16 pt-10 text-center max-[900px]:px-6">
          <HeroReveal delay={HERO_UP_DELAYS[0]}>
            <h1 className="text-fc-display-hero mx-auto mb-5 max-w-[900px] font-extrabold text-fc-ink">
              One Platform.
              <br />
              Every <span className="text-fc-primary">Information.</span>
            </h1>
          </HeroReveal>

          <HeroReveal delay={HERO_UP_DELAYS[1]} className="mx-auto mb-8 max-w-[540px]">
            <p className="text-fc-lead text-fc-muted">
              Cari bisnis, sekolah, klub, dan layanan publik dari Sabang
              sampai Merauke.
            </p>
          </HeroReveal>

          <HeroReveal delay={HERO_UP_DELAYS[2]}>
            <HeroSearchBar />
          </HeroReveal>
        </div>

        <HeroMap />

        <HeroReveal
          delay={HERO_UP_DELAYS[3]}
          className="mx-auto flex max-w-[1280px] flex-wrap justify-center gap-10 px-16 pt-2 text-fc-nav font-semibold text-fc-ink-soft max-[900px]:gap-6 max-[900px]:px-6"
        >
          {tempTrustRow.map((item) => (
            <span key={item}>{item}</span>
          ))}
        </HeroReveal>
      </div>
    </div>
  );
}
