import type { Metadata } from "next";
import { Suspense } from "react";
import { SiteNav } from "@/components/site/site-nav";
import { SiteFooter } from "@/components/site/site-footer";
import { DirectoryFilters } from "@/components/directory/directory-filters";
import { EntityCard } from "@/components/directory/entity-card";
import { getCategories } from "@/lib/api/categories";
import { getProvinces } from "@/lib/api/regions";
import { getDirectory } from "@/lib/api/directory";
import { SponsoredSlot } from "@/components/ads/sponsored-slot";

export const metadata: Metadata = {
  title: "Direktori Entitas",
  description:
    "Cari dan jelajahi bisnis, sekolah, layanan publik, dan komunitas yang terdaftar di Flo City dari seluruh Indonesia.",
  alternates: { canonical: "/direktori" },
  openGraph: {
    title: "Direktori Entitas | Flo City",
    description:
      "Cari dan jelajahi bisnis, sekolah, layanan publik, dan komunitas yang terdaftar di Flo City.",
    url: "/direktori",
    siteName: "Flo City",
    locale: "id_ID",
    type: "website",
  },
};

/**
 * Halaman direktori. Server-rendered (PRD §11.3, §19 poin 4): hanya form
 * filter berjalan di client (state input + Select), hasil pencarian tetap
 * di-fetch dan di-render di server lewat `<Results>` yang dibungkus
 * `<Suspense>` karena membaca `searchParams` per request (skill
 * design-system, invarian halaman publik server-rendered; Next.js 16
 * cacheComponents mewajibkan Suspense untuk akses searchParams, lihat
 * laporan untuk detail).
 */
export default function DirectoryPage(props: PageProps<"/direktori">) {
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

          <div className="mx-auto max-w-[1280px] px-16 pb-10 pt-4 max-[900px]:px-6">
            <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink">
              Direktori Entitas
            </h1>
            <p className="mt-3 max-w-[540px] text-fc-lead text-fc-muted">
              Cari bisnis, sekolah, klub, dan layanan publik dari Sabang sampai
              Merauke.
            </p>

            <div className="mt-8 max-w-[800px]">
              <Suspense fallback={<FiltersFallback />}>
                <FiltersLoader />
              </Suspense>
            </div>
          </div>
        </div>

        {/* Slot terpisah di atas hasil, BUKAN sisipan di dalam daftar: pencarian
            tetap murni relevansi (keputusan user 2026-12-17). */}
        <div className="pt-6">
          <Suspense fallback={null}>
            <SponsoredSlot placement="directory" />
          </Suspense>
        </div>

        <div className="mx-auto max-w-[1280px] px-16 pb-10 pt-2 max-[900px]:px-6">
          <Suspense fallback={<ResultsFallback />}>
            <Results searchParams={props.searchParams} />
          </Suspense>
        </div>
      </div>
      <SiteFooter />
    </>
  );
}

function FiltersFallback() {
  return (
    <div
      aria-hidden="true"
      className="h-[64px] rounded-pill bg-white shadow-fc-search max-[900px]:h-[180px] max-[900px]:rounded-[28px]"
    />
  );
}

async function FiltersLoader() {
  const [categories, provinces] = await Promise.all([getCategories(), getProvinces()]);
  return <DirectoryFilters categories={categories} provinces={provinces} />;
}

function ResultsFallback() {
  return (
    <div
      aria-hidden="true"
      className="grid gap-[18px]"
      style={{ gridTemplateColumns: "repeat(auto-fit, minmax(250px, 1fr))" }}
    >
      {[0, 1, 2, 3].map((item) => (
        <div key={item} className="h-[260px] rounded-card bg-white shadow-fc-card" />
      ))}
    </div>
  );
}

async function Results({
  searchParams,
}: Pick<PageProps<"/direktori">, "searchParams">) {
  const params = await searchParams;
  const q = typeof params.q === "string" ? params.q : undefined;
  const category = typeof params.category === "string" ? params.category : undefined;
  const province = typeof params.province === "string" ? params.province : undefined;
  const regency = typeof params.regency === "string" ? params.regency : undefined;
  const pageParam = typeof params.page === "string" ? Number(params.page) : undefined;

  const result = await getDirectory({ q, category, province, regency, page: pageParam });

  if (result.data.length === 0) {
    return (
      <div className="rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
        <p className="text-fc-body text-fc-muted">
          Belum ada entitas yang cocok dengan pencarian ini.
        </p>
      </div>
    );
  }

  return (
    <>
      <p className="mb-5 text-fc-body-sm text-fc-muted">
        <span className="tabular-nums">{result.meta.total}</span> entitas ditemukan
      </p>
      <div
        className="grid gap-[18px]"
        style={{ gridTemplateColumns: "repeat(auto-fit, minmax(250px, 1fr))" }}
      >
        {result.data.map((entity) => (
          <EntityCard key={entity.id} entity={entity} />
        ))}
      </div>
    </>
  );
}
