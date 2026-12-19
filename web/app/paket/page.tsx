import type { Metadata } from "next";
import { Suspense } from "react";
import { SiteNav } from "@/components/site/site-nav";
import { SiteFooter } from "@/components/site/site-footer";
import { PlanLadder } from "@/components/site/plan-ladder";
import { PlanMatrix } from "@/components/site/plan-matrix";
import { getPublicPlans } from "@/lib/api/plans";
import { siteUrl } from "@/lib/site-url";
import { safeJsonLd } from "@/lib/json-ld";

export const metadata: Metadata = {
  title: "Paket",
  description:
    "Bandingkan paket Flo City — profil dasar gratis selamanya, tingkatkan untuk galeri lebih besar dan fitur tambahan.",
  alternates: { canonical: "/paket" },
  openGraph: {
    title: "Paket | Flo City",
    description:
      "Bandingkan paket Flo City — profil dasar gratis selamanya, tingkatkan untuk galeri lebih besar dan fitur tambahan.",
    url: "/paket",
    siteName: "Flo City",
    locale: "id_ID",
    type: "website",
  },
};

/**
 * Halaman harga publik (PRD §11.3, §19 poin 4 — orang membaca paket
 * sebelum mendaftar, jadi halaman ini wajib terindeks). Seluruh harga,
 * nama, dan fitur dibaca dari `GET /api/plans` (CLAUDE.md "daftar paket,
 * harga ... tidak hardcode") — nol angka ter-commit ke JSX di sini.
 *
 * `<Suspense>` membungkus bagian yang membaca data (bukan `instant =
 * false`): ini halaman PUBLIK tanpa cookie, jadi shell PPR tetap berharga
 * untuk SEO/muat cepat (skill design-system, beda dengan dashboard yang
 * seluruhnya di balik login).
 */
export default function PlansPage() {
  return (
    <>
      <div className="flex-1">
        <div
          className="relative"
          style={{
            background:
              "linear-gradient(180deg, #E9F1FB 0%, #E9F1FB 72%, #F4F8FC 100%)",
          }}
        >
          <SiteNav />

          <div className="mx-auto max-w-[1280px] px-16 pb-12 pt-6 text-center max-[900px]:px-6">
            <h1 className="mx-auto max-w-[700px] text-fc-h2-lg font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
              Satu paket untuk setiap tahap
            </h1>
            <p className="mx-auto mt-3 max-w-[540px] text-fc-lead text-fc-muted">
              Profil dasar gratis selamanya. Tingkatkan kapan pun Anda butuh
              lebih banyak galeri atau fitur tambahan.
            </p>
          </div>
        </div>

        <div className="mx-auto max-w-[1280px] px-16 py-14 max-[900px]:px-6 max-[900px]:py-10">
          <Suspense fallback={<PlanComparisonFallback />}>
            <PlanSection />
          </Suspense>
        </div>

        <script
          type="application/ld+json"
          dangerouslySetInnerHTML={{ __html: safeJsonLd(structuredDataPlaceholder()) }}
        />
      </div>
      <SiteFooter />
    </>
  );
}

async function PlanSection() {
  const plans = await getPublicPlans();
  return (
    <>
      <PlanLadder plans={plans} moreHref="#perbandingan" />
      <div className="mt-20 max-[900px]:mt-14">
        <PlanMatrix plans={plans} />
      </div>
    </>
  );
}

function PlanComparisonFallback() {
  return (
    <div
      aria-hidden="true"
      className="grid gap-[18px]"
      style={{ gridTemplateColumns: "repeat(auto-fit, minmax(230px, 1fr))" }}
    >
      {[0, 1, 2, 3].map((item) => (
        <div key={item} className="h-[480px] rounded-card bg-fc-bg-hero" />
      ))}
    </div>
  );
}

/**
 * Structured data minimal (`OfferCatalog`) — dibangun dari `siteUrl()`
 * saja (tidak dari harga, yang baru tersedia di dalam `<Suspense>` dan
 * berubah tanpa rebuild). Memberi crawler sinyal bahwa halaman ini
 * menjual sesuatu tanpa menduplikasi data harga yang sudah ada di DOM.
 */
function structuredDataPlaceholder() {
  return {
    "@context": "https://schema.org",
    "@type": "OfferCatalog",
    name: "Paket Flo City",
    url: siteUrl("/paket"),
  };
}
