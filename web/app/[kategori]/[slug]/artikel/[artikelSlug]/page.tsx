import type { Metadata } from "next";
import { notFound } from "next/navigation";
import Image from "next/image";
import Link from "next/link";
import { SiteNav } from "@/components/site/site-nav";
import { SiteFooter } from "@/components/site/site-footer";
import { getPublicEntity } from "@/lib/api/directory";
import { getPublicArticle } from "@/lib/api/public-articles";
import { getClientIp } from "@/lib/client-ip";
import { isNotFound } from "@/lib/api/client";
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

  const description = article.excerpt ?? `Artikel dari ${entity.name} di Flo City.`;
  const canonicalPath = `/${entity.category.slug}/${entity.slug}/artikel/${article.slug}`;

  return {
    title: article.title,
    description,
    alternates: { canonical: canonicalPath },
    openGraph: {
      title: `${article.title} | ${entity.name}`,
      description,
      url: canonicalPath,
      siteName: "Flo City",
      locale: "id_ID",
      type: "article",
      publishedTime: article.published_at,
      images: article.cover ? [{ url: article.cover.url }] : undefined,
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
      name: "Flo City",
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

          {/*
            `body` SUDAH disanitasi SERVER lewat `Purify::config('articles')`
            saat ditulis (CLAUDE.md "Keamanan") — daftar-putih tag
            (`p,h2,h3,h4,b,strong,i,em,u,s,del,a[href],ul,ol,li,br,blockquote`,
            `api/config/purify.php`). Halaman ini me-render HASIL sanitasi
            itu apa adanya; TIDAK menambah sanitasi klien sebagai pengganti
            (sanitasi klien bisa dilewati, sanitasi server tidak).

            Tidak memakai `@tailwindcss/typography` (belum terpasang di
            project ini) — gaya tag mentah dipetakan manual lewat selector
            turunan supaya tidak menambah dependensi baru untuk dua
            pekerjaan ini.
          */}
          <div
            className="text-fc-body text-fc-ink-soft [&_a]:text-fc-primary [&_a]:underline [&_blockquote]:border-l-2 [&_blockquote]:border-fc-line [&_blockquote]:pl-4 [&_blockquote]:text-fc-muted [&_h2]:mt-8 [&_h2]:text-fc-h3-card [&_h2]:font-semibold [&_h2]:text-fc-ink [&_h3]:mt-6 [&_h3]:text-fc-h3-card [&_h3]:font-semibold [&_h3]:text-fc-ink [&_h4]:mt-5 [&_h4]:font-semibold [&_h4]:text-fc-ink [&_li]:mt-1 [&_ol]:mt-4 [&_ol]:list-decimal [&_ol]:pl-5 [&_p]:mt-4 [&_ul]:mt-4 [&_ul]:list-disc [&_ul]:pl-5 [&>*:first-child]:mt-0"
            dangerouslySetInnerHTML={{ __html: article.body }}
          />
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
