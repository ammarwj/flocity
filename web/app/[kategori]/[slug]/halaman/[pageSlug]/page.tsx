import type { Metadata } from "next";
import Image from "next/image";
import Link from "next/link";
import { notFound } from "next/navigation";
import { cache } from "react";
import { BadgeCheck } from "lucide-react";
import { ContactDock, ContactDockSpacer } from "@/components/entity/contact-dock";
import { ContactPanel } from "@/components/entity/contact-panel";
import { EntityLogo } from "@/components/entity/entity-logo";
import { FormList } from "@/components/entity/form-list";
import { ProfileEventTracker } from "@/components/entity/profile-event-tracker";
import { ProfileMenu } from "@/components/entity/profile-menu";
import { RichText } from "@/components/entity/rich-text";
import { SiteFooter } from "@/components/site/site-footer";
import { SiteNav } from "@/components/site/site-nav";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { isNotFound } from "@/lib/api/client";
import { entityPreviewImages } from "@/lib/og/entity-preview";
import { getPublicEntity } from "@/lib/api/directory";
import { getPublicPage } from "@/lib/api/pages";
import { cn } from "@/lib/cn";
import { getClientIp } from "@/lib/client-ip";
import { htmlToText } from "@/lib/html-text";
import { safeJsonLd } from "@/lib/json-ld";
import { siteUrl } from "@/lib/site-url";
import { tintOrDefault } from "@/lib/tint-contrast";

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
  const text = htmlToText(body);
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
      images: page.image ? [{ url: page.image.url }] : entityPreviewImages(entity),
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

  const forms = entity.forms ?? [];
  const location = entity.location;
  const hasContact =
    entity.links.length > 0 ||
    Boolean(entity.opening_hours || location?.address || location?.maps_url || location?.regency || location?.province);
  const hasAside = hasContact || forms.length > 0;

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

          <div className="mx-auto max-w-[1280px] px-16 pt-4 pb-8 max-[900px]:px-6 max-[900px]:pt-0 max-[900px]:pb-6">
            <div className="flex items-center justify-between gap-8">
              <Link href={entityPath} className="group flex min-w-0 items-center gap-4">
                <EntityLogo
                  entity={entity}
                  className="size-16 rounded-float border-3 border-fc-surface text-[26px] shadow-fc-card max-[900px]:size-13 max-[900px]:text-[22px]"
                />
                <span className="min-w-0">
                  <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span className="text-[22px] leading-snug font-bold tracking-[-0.3px] [overflow-wrap:anywhere] text-fc-ink group-hover:text-fc-primary max-[900px]:text-fc-lead">
                      {entity.name}
                    </span>
                    {entity.verification_status === "verified" && (
                      <Badge variant="ok">
                        <BadgeCheck className="size-3.5" aria-hidden />
                        Terverifikasi
                      </Badge>
                    )}
                  </span>
                  <span className="block text-fc-body-sm text-fc-muted">{entity.category.name}</span>
                </span>
              </Link>
              {entity.cta && (
                <Button
                  className="shrink-0 max-[900px]:hidden"
                  render={<a href={entity.cta.url} target="_blank" rel="noopener noreferrer nofollow ugc" />}
                >
                  {entity.cta.label}
                </Button>
              )}
            </div>
            <ProfileMenu entity={entity} current={page.slug} className="mt-6 max-[900px]:mt-4" />
          </div>
        </div>

        {/* Kolomnya sama dengan profil, jadi pindah menu tidak menggeser apa pun. */}
        <div
          className={cn(
            "mx-auto grid max-w-[1280px] items-start gap-12 px-16 pb-16 max-[900px]:gap-6 max-[900px]:px-6 max-[900px]:pb-12",
            hasAside && "min-[900px]:grid-cols-[minmax(0,1fr)_380px]"
          )}
        >
          <main className="min-w-0 overflow-hidden rounded-panel bg-fc-surface shadow-fc-card max-[900px]:rounded-card">
            {page.image && (
              <div className="flex justify-center" style={{ backgroundColor: tintOrDefault(entity.category.tint) }}>
                {/* Utuh, tidak dipotong: bisa jadi denah, bagan, atau foto tegak. */}
                <Image
                  src={page.image.url}
                  alt=""
                  width={imageWidth}
                  height={imageHeight}
                  sizes="(min-width: 1280px) 724px, 100vw"
                  // Lebar dihitung, bukan `w-auto`: `srcset` membuat ukuran asli gambar
                  // terbaca lebih kecil di layar retina. Tingginya paling banyak 560px.
                  style={{ maxWidth: Math.min(imageWidth, Math.round((560 * imageWidth) / imageHeight)) }}
                  className="h-auto w-full"
                  priority
                />
              </div>
            )}
            <div className="px-12 pt-11 pb-14 max-[900px]:px-5 max-[900px]:pt-7 max-[900px]:pb-9">
              <h1 className="text-[46px] leading-[1.08] font-extrabold tracking-[-1.5px] [overflow-wrap:anywhere] text-fc-ink max-[900px]:text-[32px] max-[900px]:tracking-[-0.8px]">
                {page.title}
              </h1>
              <RichText
                html={page.body}
                className="mt-6 max-w-[66ch] [&>p:first-child]:text-fc-lead [&>p:first-child]:text-fc-ink max-[900px]:mt-5"
              />
            </div>
          </main>

          {hasAside && (
            <aside className="flex flex-col gap-5 min-[900px]:sticky min-[900px]:top-8">
              {hasContact && <ContactPanel location={entity.location} links={entity.links} opening={entity.opening_hours} />}
              <FormList
                forms={forms}
                categorySlug={entity.category.slug}
                entitySlug={entity.slug}
              />
            </aside>
          )}
        </div>

        <ProfileEventTracker slug={entity.slug} countView={false} />
        <script
          type="application/ld+json"
          dangerouslySetInnerHTML={{ __html: safeJsonLd(structuredData) }}
        />
      </div>
      <SiteFooter />
      <ContactDockSpacer links={entity.links} location={entity.location} />
      <ContactDock links={entity.links} location={entity.location} />
    </>
  );
}
