import type { Metadata } from "next";
import { notFound } from "next/navigation";
import Image from "next/image";
import Link from "next/link";
import { SiteNav } from "@/components/site/site-nav";
import { Button } from "@/components/ui/button";
import { RichText } from "@/components/entity/rich-text";
import { SiteFooter } from "@/components/site/site-footer";
import { getPublicEntity } from "@/lib/api/directory";
import { getPublicArticle } from "@/lib/api/public-articles";
import { getClientIp } from "@/lib/client-ip";
import { isNotFound } from "@/lib/api/client";
import { entityPreviewImages } from "@/lib/og/entity-preview";
import type { PublicEntity } from "@/lib/api/types";
import { formatTanggal } from "@/lib/utils";
import { siteUrl } from "@/lib/site-url";
import { safeJsonLd } from "@/lib/json-ld";

/**
 * Detail artikel — `flocity.id/<kategori>/<slug>/artikel/<artikelSlug>`
 * (Phase 4 Tahap 3, docs/phase4-progress.md). Server component murni,
 * nol "use client" di seluruh halaman (CLAUDE.md "halaman publik
 * di-render di server") — tidak ada interaksi sama sekali di sini.
 *
 * `instant = false`, BUKAN `<Suspense>` — menyimpang dari saran teks
 * rencana Tahap 3 ("<Suspense> seperti app/direktori"), dan
 * penyimpangan ini dicatat sadar di laporan: `app/direktori` memakai
 * Suspense karena ia membaca `searchParams` di tengah pohon yang bisa
 * diprerender sebagian (filter + shell statis). Halaman ini seperti
 * `app/[kategori]/[slug]/page.tsx` dan `app/layanan/[slug]/page.tsx`
 * sendiri — segmen dinamis TAK TERBATAS tanpa `generateStaticParams`
 * (entitas dan artikel terus bertambah lewat dashboard) — pola yang
 * SUDAH terbukti landed, bukan rencana. Mengikuti sibling yang sudah
 * ada lebih aman daripada menambah pola Suspense ketiga untuk kasus
 * yang sama.
 *
 * 404 (bukan 403) untuk artikel `draft`, artikel di luar batas
 * `articles_max` sesudah downgrade, entitas belum terpublikasi, ATAU
 * kategori di URL tidak cocok kategori entitas — empat jalur, satu
 * `notFound()`. `getPublicEntity`/`getPublicArticle` keduanya
 * meneruskan `clientIp` (`lib/client-ip.ts`) ke limiter
 * `public-articles` — tanpa itu SATU pengunjung memakai limit SEMUA
 * pengunjung lewat web (pelajaran audit Phase 3, mengikat untuk tahap
 * ini).
 */
export const instant = false;

async function loadEntityAndArticle(
  kategori: string,
  slug: string,
  articleSlug: string,
  clientIp: string | null
) {
  let entity: PublicEntity;
  try {
    entity = await getPublicEntity(slug);
  } catch (error) {
    if (isNotFound(error)) notFound();
    throw error;
  }
  if (entity.category.slug !== kategori) notFound();

  try {
    const article = await getPublicArticle(entity.slug, articleSlug, clientIp);
    return { entity, article };
  } catch (error) {
    if (isNotFound(error)) notFound();
    throw error;
  }
}

export async function generateMetadata(
  props: PageProps<"/[kategori]/[slug]/artikel/[artikelSlug]">
): Promise<Metadata> {
  const { kategori, slug, artikelSlug } = await props.params;
  const clientIp = await getClientIp();
  const { entity, article } = await loadEntityAndArticle(kategori, slug, artikelSlug, clientIp);

  const description = article.excerpt ?? `Artikel dari ${entity.name} di Flocity.`;
  const canonicalPath = `/${entity.category.slug}/${entity.slug}/artikel/${article.slug}`;

  return {
    title: article.title,
    description,
    alternates: { canonical: canonicalPath },
    openGraph: {
      title: `${article.title} | ${entity.name}`,
      description,
      url: canonicalPath,
      siteName: "Flocity",
      locale: "id_ID",
      type: "article",
      publishedTime: article.published_at,
      images: article.cover ? [{ url: article.cover.url }] : entityPreviewImages(entity),
    },
  };
}

export default async function EntityArticlePage(
  props: PageProps<"/[kategori]/[slug]/artikel/[artikelSlug]">
) {
  const { kategori, slug, artikelSlug } = await props.params;
  const clientIp = await getClientIp();
  const { entity, article } = await loadEntityAndArticle(kategori, slug, artikelSlug, clientIp);

  const canonicalPath = `/${entity.category.slug}/${entity.slug}/artikel/${article.slug}`;

  const structuredData = {
    "@context": "https://schema.org",
    "@type": "Article",
    headline: article.title,
    description: article.excerpt ?? undefined,
    datePublished: article.published_at,
    image: article.cover ? article.cover.url : undefined,
    mainEntityOfPage: siteUrl(canonicalPath),
    author: {
      "@type": "Organization",
      name: entity.name,
      url: siteUrl(`${entity.category.slug}/${entity.slug}`),
    },
    publisher: {
      "@type": "Organization",
      name: "Flocity",
    },
  };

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

          <div className="mx-auto max-w-[900px] px-16 pb-10 pt-4 max-[900px]:px-6">
            <nav
              aria-label="Jejak navigasi"
              className="mb-4 flex flex-wrap items-center text-fc-body-sm text-fc-muted"
            >
              <Link
                href={`/${entity.category.slug}/${entity.slug}`}
                className="inline-flex min-h-11 items-center hover:text-fc-primary"
              >
                {entity.name}
              </Link>
              <span className="mx-2">/</span>
              <Link
                href={`/${entity.category.slug}/${entity.slug}/artikel`}
                className="inline-flex min-h-11 items-center hover:text-fc-primary"
              >
                Artikel
              </Link>
            </nav>

            <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
              {article.title}
            </h1>
            <p className="mt-3 text-fc-body-sm text-fc-muted">
              Diterbitkan {formatTanggal(article.published_at)} oleh {entity.name}
            </p>
          </div>
        </div>

        <div className="mx-auto max-w-[900px] px-16 py-10 max-[900px]:px-6">
          {article.cover && (
            <div className="relative mb-8 h-[280px] w-full overflow-hidden rounded-card max-[900px]:h-[180px]">
              <Image
                src={article.cover.url}
                alt={article.title}
                fill
                sizes="(min-width: 900px) 900px, 100vw"
                className="object-cover"
                priority
              />
            </div>
          )}

          <RichText html={article.body} />

          <div className="mt-12 border-t border-fc-line pt-6">
            <Button
              variant="outline"
              render={<Link href={`/${entity.category.slug}/${entity.slug}/artikel`} />}
            >
              Lihat semua artikel
            </Button>
          </div>
        </div>

        <script
          type="application/ld+json"
          dangerouslySetInnerHTML={{ __html: safeJsonLd(structuredData) }}
        />
      </div>
      <SiteFooter />
    </>
  );
}
