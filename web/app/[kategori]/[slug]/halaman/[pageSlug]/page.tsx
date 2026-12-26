import type { Metadata } from "next";
import Image from "next/image";
import Link from "next/link";
import { notFound } from "next/navigation";
import { cache } from "react";
import { ProfileMenu } from "@/components/entity/profile-menu";
import { SiteFooter } from "@/components/site/site-footer";
import { SiteNav } from "@/components/site/site-nav";
import { isNotFound } from "@/lib/api/client";
import { getPublicEntity } from "@/lib/api/directory";
import { getPublicPage } from "@/lib/api/pages";
import { getClientIp } from "@/lib/client-ip";
import { safeJsonLd } from "@/lib/json-ld";
import { plainParagraphs } from "@/lib/plain-paragraphs";
import { siteUrl } from "@/lib/site-url";

/** Sub halaman profil. `instant = false`: alasan sama dengan `/[kategori]/[slug]`. */
export const instant = false;

const load = cache(async (kategori: string, slug: string, pageSlug: string) => {
  const clientIp = await getClientIp();
  try {
    const entity = await getPublicEntity(slug);
    if (entity.category.slug !== kategori) notFound();
    const page = await getPublicPage(entity.slug, pageSlug, clientIp);
    return { entity, page, path: `/${entity.category.slug}/${entity.slug}/halaman/${page.slug}` };
  } catch (error) {
    if (isNotFound(error)) notFound();
    throw error;
  }
});

/** Awal isi halaman, dipotong di batas kata. */
function summary(body: string): string {
  const text = body.replace(/\s+/g, " ").trim();
  return text.length <= 155 ? text : `${text.slice(0, 155).replace(/\s+\S*$/, "")}...`;
}

export async function generateMetadata(
  props: PageProps<"/[kategori]/[slug]/halaman/[pageSlug]">
): Promise<Metadata> {
  const { kategori, slug, pageSlug } = await props.params;
  const { entity, page, path } = await load(kategori, slug, pageSlug);
  const title = `${page.title} | ${entity.name}`;
  const description = summary(page.body);

  return {
    title,
    description,
    alternates: { canonical: path },
    openGraph: {
      title,
      description,
      url: path,
      siteName: "Flocity",
      locale: "id_ID",
      type: "website",
      images: page.image ? [{ url: page.image.url }] : undefined,
    },
  };
}

export default async function EntitySubPage(
  props: PageProps<"/[kategori]/[slug]/halaman/[pageSlug]">
) {
  const { kategori, slug, pageSlug } = await props.params;
  const { entity, page, path } = await load(kategori, slug, pageSlug);
  const entityPath = `/${entity.category.slug}/${entity.slug}`;
  const imageWidth = page.image?.width ?? 1600;
  const imageHeight = page.image?.height ?? 900;

  const structuredData = {
    "@context": "https://schema.org",
    "@type": "WebPage",
    name: page.title,
    url: siteUrl(path),
    dateModified: page.updated_at,
    primaryImageOfPage: page.image?.url,
    about: { "@type": "Organization", name: entity.name, url: siteUrl(entityPath) },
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

          <div className="mx-auto max-w-[900px] px-16 pt-4 pb-10 max-[900px]:px-6">
            <Link
              href={entityPath}
              className="inline-flex min-h-11 items-center gap-3 font-semibold text-fc-ink hover:text-fc-primary"
            >
              {entity.logo && (
                <Image
                  src={entity.logo.url}
                  alt=""
                  width={44}
                  height={44}
                  className="size-11 rounded-icon object-cover"
                />
              )}
              {entity.name}
            </Link>
            <ProfileMenu entity={entity} current={page.slug} className="mt-3" />
            <h1 className="mt-8 text-fc-h2 font-bold tracking-[-0.8px] [overflow-wrap:anywhere] text-fc-ink max-[900px]:text-[28px]">
              {page.title}
            </h1>
          </div>
        </div>

        <div className="mx-auto max-w-[900px] px-16 pb-16 max-[900px]:px-6 max-[900px]:pb-12">
          {page.image && (
            // Utuh, tidak dipotong: bisa jadi denah, bagan, atau foto tegak.
            <Image
              src={page.image.url}
              alt=""
              width={imageWidth}
              height={imageHeight}
              sizes="(min-width: 900px) 772px, 100vw"
              // Lebar dihitung, bukan `w-auto`: `srcset` membuat ukuran asli gambar
              // terbaca lebih kecil di layar retina. Tingginya paling banyak 560px.
              style={{ maxWidth: Math.min(imageWidth, Math.round((560 * imageWidth) / imageHeight)) }}
              className="mb-8 h-auto w-full rounded-card"
              priority
            />
          )}
          <div className="flex max-w-[70ch] flex-col gap-4 text-fc-body text-fc-ink-soft">
            {plainParagraphs(page.body).map((paragraph, index) => (
              <p key={index} className="[overflow-wrap:anywhere] whitespace-pre-line">
                {paragraph}
              </p>
            ))}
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
