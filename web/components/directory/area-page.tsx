import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { cache, Suspense } from "react";
import { SponsoredSlot } from "@/components/ads/sponsored-slot";
import { AreaLinks } from "@/components/directory/area-links";
import { DirectoryFilters } from "@/components/directory/directory-filters";
import { EntityCard } from "@/components/directory/entity-card";
import { FeaturedInCategory } from "@/components/directory/featured-in-category";
import { EmptyResults } from "@/components/site/empty-results";
import { GrowingGrid } from "@/components/site/growing-grid";
import { LoadMore } from "@/components/site/load-more";
import { SiteFooter } from "@/components/site/site-footer";
import { SiteNav } from "@/components/site/site-nav";
import { getCategories } from "@/lib/api/categories";
import { getAreaEntities, getAreas } from "@/lib/api/directory";
import { getProvinces } from "@/lib/api/regions";
import {
  ALL_CATEGORIES,
  areaPath,
  areaTitle,
  citiesOf,
  isIndexable,
  totalsByCategory,
} from "@/lib/directory-area";
import { safeJsonLd } from "@/lib/json-ld";
import { loadUpTo } from "@/lib/load-more";
import { siteUrl } from "@/lib/site-url";

/**
 * Isi `/direktori/<kategori>` dan `/direktori/<kategori|semua>/<kota>`:
 * daftar yang sama dengan direktori, di alamat tetap yang bisa ditemukan
 * lewat mesin pencari ("Bisnis dan UMKM di Kota Kupang").
 *
 * Kategori yang ada tetapi belum berisi tetap terbuka dengan keterangan
 * (beranda menautkannya); kategori atau kota yang tidak dikenal 404.
 */
const loadArea = cache(async (categorySlug: string, regencySlug: string | null) => {
  const [categories, areas] = await Promise.all([getCategories(), getAreas()]);

  const category = categories.find((item) => item.slug === categorySlug) ?? null;
  if (!category && (categorySlug !== ALL_CATEGORIES || !regencySlug)) notFound();

  const city = regencySlug ? citiesOf(areas, null).find((item) => item.slug === regencySlug) : null;
  if (regencySlug && !city) notFound();

  return {
    categories,
    areas,
    category,
    city: city ?? null,
    total: totalsByCategory(areas, regencySlug).get(category?.slug ?? null) ?? 0,
    title: areaTitle(category?.name ?? null, city?.name ?? null),
    path: areaPath(category?.slug ?? null, regencySlug),
  };
});

export async function areaMetadata(categorySlug: string, regencySlug: string | null): Promise<Metadata> {
  const { category, city, total, title, path } = await loadArea(categorySlug, regencySlug);
  const place = city ? `${city.name}, ${city.province.name}` : "seluruh Indonesia";
  const description =
    `${total} entitas${category ? ` kategori ${category.name}` : ""} di ${place}. ` +
    "Lihat alamat, kontak, dan profilnya di Flocity tanpa perlu masuk.";

  return {
    title,
    description,
    alternates: { canonical: path },
    robots: isIndexable(total) ? undefined : { index: false, follow: true },
    openGraph: { title: `${title} | Flocity`, description, url: path, siteName: "Flocity", locale: "id_ID", type: "website" },
  };
}

export async function AreaPage({
  categorySlug,
  regencySlug,
  page,
}: {
  categorySlug: string;
  regencySlug: string | null;
  page: string | string[] | undefined;
}) {
  const { categories, areas, category, city, title, path } = await loadArea(categorySlug, regencySlug);
  const [provinces, result] = await Promise.all([
    getProvinces(),
    loadUpTo(page, (paging) =>
      getAreaEntities(category?.slug ?? null, city?.code ?? null, paging.page, paging.per_page)
    ),
  ]);

  const crumbs = [
    { name: "Direktori", path: "/direktori" },
    ...(category && city ? [{ name: category.name, path: areaPath(category.slug) }] : []),
  ];
  const totals = totalsByCategory(areas, regencySlug);

  const structuredData = [
    {
      "@context": "https://schema.org",
      "@type": "BreadcrumbList",
      itemListElement: [...crumbs, { name: city?.name ?? title, path }].map((crumb, index) => ({
        "@type": "ListItem",
        position: index + 1,
        name: crumb.name,
        item: siteUrl(crumb.path),
      })),
    },
    {
      "@context": "https://schema.org",
      "@type": "ItemList",
      name: title,
      numberOfItems: result.total,
      itemListElement: result.data.map((entity, index) => ({
        "@type": "ListItem",
        position: index + 1,
        name: entity.name,
        url: siteUrl(`${entity.category.slug}/${entity.slug}`),
      })),
    },
  ];

  return (
    <>
      <div className="flex-1">
        <div
          className="relative"
          style={{ background: "linear-gradient(180deg, #E9F1FB 0%, #E9F1FB 72%, #F4F8FC 100%)" }}
        >
          <SiteNav />
          <div className="mx-auto max-w-[1280px] px-16 pb-8 max-[900px]:px-6">
            <nav aria-label="Jejak navigasi" className="mb-2 flex flex-wrap items-center text-fc-body-sm text-fc-muted">
              {crumbs.map((crumb, index) => (
                <span key={crumb.path} className="flex items-center">
                  {index > 0 && <span className="mx-2">/</span>}
                  <Link href={crumb.path} className="inline-flex min-h-11 items-center hover:text-fc-primary">
                    {crumb.name}
                  </Link>
                </span>
              ))}
            </nav>
            <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">{title}</h1>
            <p className="mt-3 max-w-[540px] text-fc-lead text-fc-muted">
              {result.total > 0 ? (
                <>
                  <span className="tabular-nums">{result.total}</span> entitas di{" "}
                  {city ? city.province.name : "seluruh Indonesia"}
                </>
              ) : (
                "Belum ada entitas yang terdaftar"
              )}
            </p>
            <div className="mt-8">
              <Suspense fallback={null}>
                <DirectoryFilters
                  key={path}
                  categories={categories}
                  provinces={provinces}
                  initial={{ category: category?.slug, province: city?.province.code, regency: city?.code }}
                />
              </Suspense>
            </div>
          </div>
        </div>

        <Suspense fallback={null}>
          <SponsoredSlot placement="directory" className="pb-8" />
        </Suspense>
        {category && (
          <Suspense fallback={null}>
            <FeaturedInCategory category={category.slug} regency={city?.code} />
          </Suspense>
        )}

        <div className="mx-auto max-w-[1280px] px-16 pb-12 max-[900px]:px-6 max-[900px]:pb-10">
          {result.data.length === 0 ? (
            <EmptyResults
              basePath="/direktori"
              noun="entitas"
              emptyTitle={`Belum ada ${title}`}
              emptyText="Coba kategori atau kota lain di bawah ini."
              hasRegion={false}
            />
          ) : (
            <>
              <h2 className="sr-only">Daftar entitas</h2>
              <GrowingGrid>
                {result.data.map((entity) => (
                  <EntityCard key={entity.id} entity={entity} activeCategory={category?.slug} />
                ))}
              </GrowingGrid>
              <LoadMore
                shown={result.data.length}
                total={result.total}
                noun="entitas"
                href={result.nextPage === null ? null : `${path}?page=${result.nextPage}`}
              />
            </>
          )}
        </div>

        <AreaLinks
          title={city ? `Kategori lain di ${city.name}` : "Kategori lain"}
          links={categories
            .filter((item) => item.slug !== category?.slug && totals.has(item.slug))
            .map((item) => ({ href: areaPath(item.slug, city?.slug), label: item.name, total: totals.get(item.slug)! }))}
        />
        <AreaLinks
          title={category ? `${category.name} ${city ? "di kota lain" : "per kota"}` : "Kota lain"}
          links={citiesOf(areas, category?.slug ?? null)
            .filter((item) => item.slug !== city?.slug)
            .map((item) => ({ href: areaPath(category?.slug ?? null, item.slug), label: item.name, total: item.total }))}
        />

        <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: safeJsonLd(structuredData) }} />
      </div>
      <SiteFooter />
    </>
  );
}
