import type { Metadata } from "next";
import { Suspense } from "react";
import { SiteNav } from "@/components/site/site-nav";
import { SiteFooter } from "@/components/site/site-footer";
import { DaruratFilters } from "@/components/layanan/darurat-filters";
import { PublicServiceCard } from "@/components/layanan/public-service-card";
import { getPublicServiceCategories, getPublicServices } from "@/lib/api/public-services";
import { getProvinces } from "@/lib/api/regions";

export const metadata: Metadata = {
  title: "Layanan Darurat",
  description:
    "Nomor telepon ambulans, pemadam kebakaran, kepolisian, SAR, dan BPBD terverifikasi dari seluruh Indonesia. Gratis, tanpa login, langsung bisa ditelepon.",
  alternates: { canonical: "/layanan/darurat" },
  openGraph: {
    title: "Layanan Darurat | Flocity",
    description:
      "Nomor telepon darurat terverifikasi: ambulans, pemadam kebakaran, kepolisian, SAR, BPBD.",
    url: "/layanan/darurat",
    siteName: "Flocity",
    locale: "id_ID",
    type: "website",
  },
};

/**
 * Halaman darurat — dibuka orang yang sedang panik (brief Tahap 4):
 *
 * - Nomor telepon adalah elemen terbesar di tiap kartu, dan tombol
 *   "Telepon" (`tel:`) adalah aksi utama yang terlihat tanpa scroll atau
 *   membuka detail dulu — lihat `PublicServiceCard` varian `emergency`.
 * - NOL animasi masuk. Ini pengecualian sadar terhadap skill
 *   design-system §6 ("satu momen motion di muat halaman") — satu
 *   momen halaman ini adalah TIDAK ADA momen; `Reveal`/`motion.dev`
 *   sengaja tidak dipakai sama sekali di sini supaya konten langsung
 *   diam begitu HTML tiba, tanpa delay fade-in yang berarti apa pun
 *   bagi orang yang sedang buru-buru.
 * - Filter (`DaruratFilters`) ADA tapi TIDAK memblokir konten: daftar
 *   layanan darurat sudah tampil penuh sebelum filter apa pun disentuh
 *   (`?emergency=1` diterapkan di server tanpa menunggu input), filter
 *   hanya mempersempit ke wilayah/jenis warga.
 * - Server-rendered sepenuhnya (PRD §11.3, §19 poin 4) — ini halaman
 *   yang paling sering dicari lewat Google saat orang panik, jadi SEO
 *   di sini bukan hal sekunder.
 */
export default function LayananDaruratPage(props: PageProps<"/layanan/darurat">) {
  return (
    <>
      <div className="flex-1">
        <SiteNav />

        <div className="mx-auto max-w-[1280px] px-16 pb-10 pt-4 max-[900px]:px-6">
          <div className="rounded-panel bg-fc-danger-bg p-10 max-[900px]:p-6">
            <p className="text-fc-eyebrow font-bold tracking-[1.4px] text-fc-danger uppercase">
              Layanan publik
            </p>
            <h1 className="mt-2 text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink">
              Butuh bantuan darurat?
            </h1>
            <p className="mt-2 max-w-[540px] text-fc-lead text-fc-muted">
              Gratis, terverifikasi, dan diperbarui berkala. Ketuk tombol Telepon untuk langsung
              menghubungi.
            </p>
          </div>

          <div className="mt-6">
            <Suspense fallback={<FiltersFallback />}>
              <FiltersLoader />
            </Suspense>
          </div>
        </div>

        <div className="mx-auto max-w-[1280px] px-16 pb-14 pt-2 max-[900px]:px-6">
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
  return <div aria-hidden="true" className="h-[64px] rounded-float bg-white shadow-fc-card" />;
}

async function FiltersLoader() {
  const [allCategories, provinces] = await Promise.all([
    getPublicServiceCategories(),
    getProvinces(),
  ]);
  const categories = allCategories.filter((category) => category.is_emergency);
  return <DaruratFilters categories={categories} provinces={provinces} />;
}

/**
 * `auto-fill`, bukan `auto-fit`: satu layanan tetap selebar satu kolom,
 * tidak melar selebar halaman dengan separuh kartu kosong.
 */
const GRID = "grid grid-cols-[repeat(auto-fill,minmax(min(100%,320px),1fr))] gap-4.5";

function ResultsFallback() {
  return (
    <div aria-hidden="true" className={GRID}>
      {[0, 1, 2, 3].map((item) => (
        <div key={item} className="h-[320px] rounded-card bg-white shadow-fc-card" />
      ))}
    </div>
  );
}

async function Results({
  searchParams,
}: Pick<PageProps<"/layanan/darurat">, "searchParams">) {
  const params = await searchParams;
  const q = typeof params.q === "string" && params.q.trim() ? params.q.trim() : undefined;
  const category = typeof params.category === "string" ? params.category : undefined;
  const province = typeof params.province === "string" ? params.province : undefined;
  const regency = typeof params.regency === "string" ? params.regency : undefined;
  const pageParam = typeof params.page === "string" ? Number(params.page) : undefined;

  const result = await getPublicServices({
    emergency: true,
    q,
    category,
    province,
    regency,
    page: pageParam,
  });

  if (result.data.length === 0) {
    return (
      <div className="rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
        <p className="text-fc-body text-fc-muted">
          Belum ada layanan darurat yang cocok dengan pencarian ini. Coba kata lain, atau hapus
          filter wilayah dan jenis layanan.
        </p>
      </div>
    );
  }

  return (
    <div className={GRID}>
      {result.data.map((service) => (
        <PublicServiceCard key={service.ulid} service={service} emergency />
      ))}
    </div>
  );
}
