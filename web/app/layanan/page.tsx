import type { Metadata } from "next";
import { Suspense } from "react";
import { SiteNav } from "@/components/site/site-nav";
import { filterHref } from "@/components/shell/filter-bar";
import { LoadMore } from "@/components/site/load-more";
import { loadUpTo } from "@/lib/load-more";
import { EmptyResults } from "@/components/site/empty-results";
import { SiteFooter } from "@/components/site/site-footer";
import { LayananFilters } from "@/components/layanan/layanan-filters";
import { PublicServiceCard } from "@/components/layanan/public-service-card";
import { getPublicServiceCategories, getPublicServices } from "@/lib/api/public-services";
import { getProvinces } from "@/lib/api/regions";
import { getClientIp } from "@/lib/client-ip";

export const metadata: Metadata = {
  title: "Layanan Publik",
  description:
    "Cari layanan publik (rumah sakit, puskesmas, kepolisian, pemadam kebakaran, dan instansi pemerintah) dari seluruh Indonesia. Gratis, tanpa login.",
  alternates: { canonical: "/layanan" },
  openGraph: {
    title: "Layanan Publik | Flocity",
    description:
      "Cari layanan publik dari seluruh Indonesia, lengkap dengan sumber data dan tanggal verifikasi.",
    url: "/layanan",
    siteName: "Flocity",
    locale: "id_ID",
    type: "website",
  },
};

/**
 * Direktori layanan publik — server-rendered (PRD §11.3, §19 poin 4).
 * Pola identik `app/direktori/page.tsx`: hanya form filter berjalan di
 * client, hasil pencarian di-fetch dan di-render di server lewat
 * `<Results>` yang dibungkus `<Suspense>` karena membaca `searchParams`
 * per request.
 */
export default function LayananPage(props: PageProps<"/layanan">) {
  return (
    <>
      <div className="flex-1">
        <div
          className="relative"
          style={{
            background: "linear-gradient(180deg, #E9F1FB 0%, #E9F1FB 72%, #F4F8FC 100%)",
          }}
        >
          <SiteNav />

          <div className="mx-auto max-w-[1280px] px-16 pb-10 pt-4 max-[900px]:px-6">
            <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink">Layanan Publik</h1>
            <p className="mt-3 max-w-[540px] text-fc-lead text-fc-muted">
              Rumah sakit, puskesmas, kepolisian, pemadam kebakaran, dan instansi pemerintah. Gratis dan tanpa masuk akun.
            </p>

            <div className="mt-8">
              <Suspense fallback={<FiltersFallback />}>
                <FiltersLoader />
              </Suspense>
            </div>
          </div>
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
      className="h-[140px] rounded-panel bg-fc-surface shadow-fc-search max-[1280px]:h-[200px] max-[900px]:h-[400px]"
    />
  );
}

async function FiltersLoader() {
  const [categories, provinces] = await Promise.all([
    getPublicServiceCategories(),
    getProvinces(),
  ]);
  return <LayananFilters categories={categories} provinces={provinces} />;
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

async function Results({ searchParams }: Pick<PageProps<"/layanan">, "searchParams">) {
  const params = await searchParams;
  const q = typeof params.q === "string" ? params.q : undefined;
  const category = typeof params.category === "string" ? params.category : undefined;
  const province = typeof params.province === "string" ? params.province : undefined;
  const regency = typeof params.regency === "string" ? params.regency : undefined;
  const district = typeof params.district === "string" ? params.district : undefined;
  const village = typeof params.village === "string" ? params.village : undefined;

  // IP pengunjung diteruskan supaya limiter `public-services-search` di API
  // menghitung per pengunjung, bukan per proses Next (audit `security` Phase 3
  // temuan 2/3: tanpa ini, 8 pencarian anonim mematikan login seluruh situs).
  // Aman di sini karena `Results` sudah dinamis — ia membaca `searchParams`;
  // `getAllPublicServices()` untuk sitemap sengaja TIDAK meneruskan apa pun
  // supaya tetap bisa di-prerender.
  const clientIp = await getClientIp();
  const result = await loadUpTo(params.page, (paging) =>
    getPublicServices({ q, category, province, regency, district, village, ...paging }, clientIp)
  );

  if (result.data.length === 0) {
    return (
      <EmptyResults
        basePath="/layanan"
        noun="layanan"
        emptyTitle="Belum ada layanan publik"
        emptyText="Layanan publik yang sudah diverifikasi akan tampil di sini."
        q={q}
        category={category}
        hasRegion={Boolean(province || regency || district || village)}
      />
    );
  }

  return (
    <>
      <p className="mb-5 text-fc-body-sm text-fc-muted">
        <span className="tabular-nums">{result.total}</span> layanan ditemukan
      </p>
      <div
        className="grid gap-[18px]"
        style={{ gridTemplateColumns: "repeat(auto-fill, minmax(250px, 1fr))" }}
      >
        {result.data.map((service) => (
          <PublicServiceCard key={service.ulid} service={service} />
        ))}
      </div>
      <LoadMore
        shown={result.data.length}
        total={result.total}
        noun="layanan"
        href={
          result.nextPage === null
            ? null
            : filterHref("/layanan", { q, category, province, regency, district, village, page: String(result.nextPage) })
        }
      />
    </>
  );
}

