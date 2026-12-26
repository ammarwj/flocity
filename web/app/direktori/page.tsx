import type { Metadata } from "next";
import { Suspense } from "react";
import { SiteNav } from "@/components/site/site-nav";
import { SiteFooter } from "@/components/site/site-footer";
import { DirectoryFilters } from "@/components/directory/directory-filters";
import { filterHref } from "@/components/shell/filter-bar";
import { LoadMore } from "@/components/site/load-more";
import { loadUpTo } from "@/lib/load-more";
import { EmptyResults } from "@/components/site/empty-results";
import { EntityCard } from "@/components/directory/entity-card";
import { getCategories } from "@/lib/api/categories";
import { getProvinces } from "@/lib/api/regions";
import { getDirectory } from "@/lib/api/directory";
import { SponsoredSlot } from "@/components/ads/sponsored-slot";

export const metadata: Metadata = {
  title: "Direktori Entitas",
  description:
    "Cari dan jelajahi bisnis, sekolah, layanan publik, dan komunitas yang terdaftar di Flocity dari seluruh Indonesia.",
  alternates: { canonical: "/direktori" },
  openGraph: {
    title: "Direktori Entitas | Flocity",
    description:
      "Cari dan jelajahi bisnis, sekolah, layanan publik, dan komunitas yang terdaftar di Flocity.",
    url: "/direktori",
    siteName: "Flocity",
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

            <div className="mt-8">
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
      className="h-[140px] rounded-panel bg-fc-surface shadow-fc-search max-[1280px]:h-[140px] max-[900px]:h-[300px]"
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
      style={{ gridTemplateColumns: "repeat(auto-fill, minmax(250px, 1fr))" }}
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

  const result = await loadUpTo(params.page, (paging) =>
    getDirectory({ q, category, province, regency, ...paging })
  );

  if (result.data.length === 0) {
    return (
      <EmptyResults
        basePath="/direktori"
        noun="entitas"
        emptyTitle="Belum ada entitas di direktori"
        emptyText="Entitas yang sudah dipublikasikan pemiliknya akan tampil di sini."
        q={q}
        category={category}
        hasRegion={Boolean(province || regency)}
      />
    );
  }

  return (
    <>
      <p className="mb-5 text-fc-body-sm text-fc-muted">
        <span className="tabular-nums">{result.total}</span> entitas ditemukan
      </p>
      <div
        className="grid gap-[18px]"
        style={{ gridTemplateColumns: "repeat(auto-fill, minmax(250px, 1fr))" }}
      >
        {result.data.map((entity) => (
          <EntityCard key={entity.id} entity={entity} />
        ))}
      </div>
      <LoadMore
        shown={result.data.length}
        total={result.total}
        noun="entitas"
        href={
          result.nextPage === null
            ? null
            : filterHref("/direktori", { q, category, province, regency, page: String(result.nextPage) })
        }
      />
    </>
  );
}
