import type { Metadata } from "next";
import { notFound } from "next/navigation";
import Link from "next/link";
import { ArticleItems } from "@/components/entity/article-list";
import { SiteNav } from "@/components/site/site-nav";
import { SiteFooter } from "@/components/site/site-footer";
import { Pagination } from "@/components/ui/pagination";
import { getPublicEntity } from "@/lib/api/directory";
import { getPublicArticles } from "@/lib/api/public-articles";
import { getClientIp } from "@/lib/client-ip";
import { isNotFound } from "@/lib/api/client";
import { entityPreviewImages } from "@/lib/og/entity-preview";

/**
 * Daftar artikel entitas — `flocity.id/<kategori>/<slug>/artikel`
 * (Phase 4 Tahap 3, docs/phase4-progress.md). Server component murni,
 * nol "use client" (CLAUDE.md "halaman publik di-render di server").
 *
 * `instant = false`, pola sama dengan `app/[kategori]/[slug]/page.tsx`
 * dan `app/layanan/[slug]/page.tsx`: tidak ada `generateStaticParams`
 * untuk entitas yang terus bertambah, jadi rute ini dirender sepenuhnya
 * dinamis per permintaan. Memanggil `getClientIp()` (membaca header
 * lewat `next/headers`) di sini AMAN tanpa `<Suspense>` justru KARENA
 * opt-out ini — alasan yang sama yang membuat `[kategori]/[slug]/page.tsx`
 * bisa membaca data dinamis di body tanpa boundary.
 *
 * 404 untuk entitas yang belum terpublikasi ATAU kategori di URL tidak
 * cocok dengan kategori entitas — sama guard dengan halaman profil induk.
 */
export const instant = false;

export async function generateMetadata(
  props: PageProps<"/[kategori]/[slug]/artikel">
): Promise<Metadata> {
  const { kategori, slug } = await props.params;
  const entity = await loadEntity(kategori, slug);

  const canonicalPath = `/${entity.category.slug}/${entity.slug}/artikel`;
  return {
    title: `Artikel ${entity.name}`,
    description: `Daftar artikel yang diterbitkan ${entity.name} di Flocity.`,
    alternates: { canonical: canonicalPath },
    openGraph: {
      url: canonicalPath,
      siteName: "Flocity",
      locale: "id_ID",
      type: "website",
      images: entityPreviewImages(entity),
    },
    // Daftar artikel per entitas adalah permukaan agregasi tipis — nilai
    // SEO-nya ada di HALAMAN ARTIKEL itu sendiri (yang punya metadata
    // lengkap + structured data sendiri), bukan di sini. `noindex` di
    // sini mencegah mesin pencari memperlakukan halaman indeks ini
    // sebagai duplikat konten dari artikel-artikelnya.
    robots: { index: false, follow: true },
  };
}

async function loadEntity(kategori: string, slug: string) {
  let entity;
  try {
    entity = await getPublicEntity(slug);
  } catch (error) {
    if (isNotFound(error)) notFound();
    throw error;
  }
  if (entity.category.slug !== kategori) notFound();
  return entity;
}

export default async function EntityArticleIndexPage(
  props: PageProps<"/[kategori]/[slug]/artikel">
) {
  const { kategori, slug } = await props.params;
  const searchParams = await props.searchParams;
  const pageParam = typeof searchParams.page === "string" ? Number(searchParams.page) : 1;
  const page = Number.isFinite(pageParam) && pageParam > 0 ? pageParam : 1;

  const entity = await loadEntity(kategori, slug);
  const clientIp = await getClientIp();
  const result = await getPublicArticles(entity.slug, page, clientIp);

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
            <nav
              aria-label="Jejak navigasi"
              className="mb-4 flex items-center text-fc-body-sm text-fc-muted"
            >
              <Link
                href={`/${entity.category.slug}/${entity.slug}`}
                className="inline-flex min-h-11 items-center hover:text-fc-primary"
              >
                {entity.name}
              </Link>
              <span className="mx-2">/</span>
              <span className="text-fc-ink">Artikel</span>
            </nav>

            <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
              Artikel {entity.name}
            </h1>
          </div>
        </div>

        <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
          {result.data.length === 0 ? (
            <div className="rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
              <p className="text-fc-body text-fc-muted">Belum ada artikel diterbitkan.</p>
            </div>
          ) : (
            <>
              <ArticleItems
                items={result.data}
                basePath={`/${entity.category.slug}/${entity.slug}/artikel`}
                layout={entity.article_layout}
                tint={entity.category.tint}
                heading="h2"
              />

              <div className="mt-6">
                <Pagination
                  currentPage={result.meta.current_page}
                  lastPage={result.meta.last_page}
                  buildHref={(targetPage) =>
                    `/${entity.category.slug}/${entity.slug}/artikel?page=${targetPage}`
                  }
                />
              </div>
            </>
          )}
        </div>
      </div>
      <SiteFooter />
    </>
  );
}
