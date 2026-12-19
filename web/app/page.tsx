import type { Metadata } from "next";
import { Suspense } from "react";
import Link from "next/link";
import { SiteNav } from "@/components/site/site-nav";
import { HeroReveal } from "@/components/site/reveal";
import { HeroSearchBar } from "@/components/site/hero-search-bar";
import { HeroMap } from "@/components/site/hero-map";
import { CategoryGrid } from "@/components/site/category-grid";
import { PlanLadder } from "@/components/site/plan-ladder";
import { LatestEntities, LatestEntitiesFallback } from "@/components/site/home/latest-entities";
import {
  EmergencyPreview,
  EmergencyPreviewFallback,
} from "@/components/site/home/emergency-preview";
import { HowItWorks } from "@/components/site/home/how-it-works";
import { OwnerFeatures } from "@/components/site/home/owner-features";
import { FaqSection } from "@/components/site/home/faq-section";
import { FinalCta } from "@/components/site/home/final-cta";
import { SiteFooter } from "@/components/site/site-footer";
import { Button } from "@/components/ui/button";
import { SponsoredSlot } from "@/components/ads/sponsored-slot";
import { HERO_UP_DELAYS } from "@/lib/motion";
import { tempTrustRow } from "@/lib/temp-landing-data";
import { getCategories } from "@/lib/api/categories";
import { getPublicPlans } from "@/lib/api/plans";

export const metadata: Metadata = {
  title: "Flo City — Satu Platform, Semua Informasi",
  description:
    "Cari bisnis, sekolah, klub, dan layanan publik dari Sabang sampai Merauke. Flo City adalah direktori digital dan pusat informasi nasional.",
  alternates: { canonical: "/" },
  openGraph: {
    title: "Flo City — Satu Platform, Semua Informasi",
    description:
      "Cari bisnis, sekolah, klub, dan layanan publik dari Sabang sampai Merauke.",
    url: "/",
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
 * Urutan section diport dari referensi/landing-page.html. Yang berupa
 * data dibaca dari API, nol hardcode (PRD §2.2 aturan 4, §5.2, §8.7):
 * kategori `GET /api/categories`, entitas terbaru `GET /api/directory`,
 * layanan darurat `GET /api/public-services?emergency=1`, paket
 * `GET /api/plans`, FAQ `GET /api/faqs`. "Cara kerja" dan "Untuk pemilik
 * entitas" adalah penjelasan produk, statis.
 *
 * Tiap section data dibungkus `<Suspense>` sendiri: satu API yang lambat
 * tidak menahan section lain, dan shell PPR tetap berisi hero + judul.
 *
 * Urutan mengikuti dua pembaca (review 2026-12-20):
 * - WARGA dulu: hero → kategori → layanan darurat → entitas terbaru →
 *   slot sponsor. Darurat naik ke posisi kedua karena ia informasi paling
 *   berguna dan bukti termudah bahwa layanan publik gratis (PRD §19 poin
 *   3). Sponsor menutup bagian warga dan TIDAK pernah bersebelahan
 *   dengan nomor darurat — iklan di samping nomor ambulans menurunkan
 *   kepercayaan pada keduanya.
 * - PEMILIK ENTITAS sesudahnya: fitur (label "Untuk pemilik entitas" =
 *   penanda pergantian pembaca, satu-satunya label selain "Layanan
 *   publik") → cara kerja → paket → FAQ → CTA. Kenapa, lalu seberapa
 *   mudah, lalu harganya, lalu keraguan, lalu ajakan.
 *
 * Label huruf besar di atas judul hanya dua, dan keduanya menandai
 * KONTEKS (layanan publik, pergantian pembaca). Section yang judulnya
 * sudah jelas sendiri tidak diberi label.
 *
 * Section "Event" dari mockup TIDAK diport — integrasi Flo Event Phase 5.
 * Satu momen motion tetap hanya di hero (skill design-system §6): tidak
 * ada section di bawah lipatan yang muncul saat di-scroll.
 */
export default function Home() {
  return (
    <>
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

        <div className="mx-auto max-w-[1280px] px-16 py-18 max-[900px]:px-6 max-[900px]:py-12">
          <h2 className="text-fc-h2 font-bold text-fc-ink max-[900px]:text-[28px]">
            Jelajahi semua yang ada di sekitar Anda
          </h2>
          <p className="mt-3 mb-8 text-fc-body text-fc-muted">
            Pilih kategori untuk melihat semua profil di dalamnya.
          </p>

          <Suspense fallback={<CategoryGridFallback />}>
            <CategorySection />
          </Suspense>
        </div>

        <Suspense fallback={<EmergencyPreviewFallback />}>
          <EmergencyPreview />
        </Suspense>

        <Suspense fallback={<LatestEntitiesFallback />}>
          <LatestEntities />
        </Suspense>

        {/* Penutup bagian warga — sengaja TIDAK bersebelahan dengan panel
            darurat. Jarak bawah disamakan dengan ritme section beranda. */}
        <Suspense fallback={null}>
          <SponsoredSlot placement="home" className="pb-18 max-[900px]:pb-12" />
        </Suspense>

        <OwnerFeatures />

        <HowItWorks />

        <div className="mx-auto max-w-[1280px] px-16 pb-18 max-[900px]:px-6 max-[900px]:pb-12">
          <div className="flex flex-wrap items-end justify-between gap-4">
            <h2 className="text-fc-h2 font-bold text-fc-ink max-[900px]:text-[28px]">
              Mulai gratis, tingkatkan saat butuh lebih
            </h2>
            <Button variant="outline" render={<Link href="/paket" />}>
              Lihat semua paket
            </Button>
          </div>

          <Suspense fallback={<PlanGridFallback />}>
            <PlanSection />
          </Suspense>
        </div>

        <Suspense fallback={null}>
          <FaqSection />
        </Suspense>

        <FinalCta />
      </div>
      <SiteFooter />
    </>
  );
}

function PlanGridFallback() {
  return (
    <div
      aria-hidden="true"
      className="mt-8 grid gap-[18px]"
      style={{ gridTemplateColumns: "repeat(auto-fit, minmax(230px, 1fr))" }}
    >
      {[0, 1, 2, 3].map((item) => (
        <div key={item} className="h-[480px] rounded-card bg-fc-bg-hero" />
      ))}
    </div>
  );
}

async function PlanSection() {
  const plans = await getPublicPlans();
  return (
    <div className="mt-8">
      <PlanLadder plans={plans} />
    </div>
  );
}

function CategoryGridFallback() {
  return (
    <div
      aria-hidden="true"
      className="grid gap-[18px] max-[900px]:grid-cols-2"
      style={{ gridTemplateColumns: "repeat(4, 1fr)", gridAutoRows: "150px" }}
    >
      <div className="col-span-2 row-span-2 rounded-card bg-fc-bg-hero" />
      {[0, 1, 2, 3, 4, 5].map((item) => (
        <div key={item} className="rounded-card bg-fc-bg-hero" />
      ))}
    </div>
  );
}

async function CategorySection() {
  const categories = await getCategories();
  return <CategoryGrid categories={categories} />;
}
