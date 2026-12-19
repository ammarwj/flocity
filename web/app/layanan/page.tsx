import type { Metadata } from "next";
import { Suspense } from "react";
import { SiteNav } from "@/components/site/site-nav";
import { SiteFooter } from "@/components/site/site-footer";
import { LayananFilters } from "@/components/layanan/layanan-filters";
import { PublicServiceCard } from "@/components/layanan/public-service-card";
import { getPublicServiceCategories, getPublicServices } from "@/lib/api/public-services";
import { getProvinces } from "@/lib/api/regions";
import { getClientIp } from "@/lib/client-ip";

export const metadata: Metadata = {
  title: "Layanan Publik",
  description:
    "Cari layanan publik — rumah sakit, puskesmas, kepolisian, pemadam kebakaran, dan instansi pemerintah — dari seluruh Indonesia. Gratis, tanpa login.",
  alternates: { canonical: "/layanan" },
  openGraph: {
    title: "Layanan Publik | Flo City",
    description:
      "Cari layanan publik dari seluruh Indonesia, lengkap dengan sumber data dan tanggal verifikasi.",
    url: "/layanan",
    siteName: "Flo City",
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
              Rumah sakit, puskesmas, kepolisian, pemadam kebakaran, dan instansi pemerintah —
              gratis dan tanpa masuk akun.
            </p>

            <div className="mt-8 max-w-[900px]">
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
    <div className="flex flex-col gap-3">
      <div
        aria-hidden="true"
        className="h-[64px] rounded-pill bg-white shadow-fc-search max-[900px]:h-[180px] max-[900px]:rounded-[28px]"
      />
      <div aria-hidden="true" className="h-[120px] rounded-float bg-white shadow-fc-card" />
    </div>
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
      style={{ gridTemplateColumns: "repeat(auto-fit, minmax(250px, 1fr))" }}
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
  const pageParam = typeof params.page === "string" ? Number(params.page) : undefined;

  // IP pengunjung diteruskan supaya limiter `public-services-search` di API
  // menghitung per pengunjung, bukan per proses Next (audit `security` Phase 3
  // temuan 2/3: tanpa ini, 8 pencarian anonim mematikan login seluruh situs).
  // Aman di sini karena `Results` sudah dinamis — ia membaca `searchParams`;
  // `getAllPublicServices()` untuk sitemap sengaja TIDAK meneruskan apa pun
  // supaya tetap bisa di-prerender.
  const result = await getPublicServices(
    {
      q,
      category,
      province,
      regency,
      district,
      village,
      page: pageParam,
    },
    await getClientIp()
  );

  if (result.data.length === 0) {
    return (
      <div className="rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
        <p className="text-fc-body text-fc-muted">
          Belum ada layanan yang cocok dengan pencarian ini.
        </p>
      </div>
    );
  }

  return (
    <>
      <p className="mb-5 text-fc-body-sm text-fc-muted">
        <span className="tabular-nums">{result.meta.total}</span> layanan ditemukan
      </p>
      <div
        className="grid gap-[18px]"
        style={{ gridTemplateColumns: "repeat(auto-fit, minmax(250px, 1fr))" }}
      >
        {result.data.map((service) => (
          <PublicServiceCard key={service.ulid} service={service} />
        ))}
      </div>
    </>
  );
}
