import type { Metadata } from "next";
import { notFound } from "next/navigation";
import Image from "next/image";
import Link from "next/link";
import { BadgeCheck, Globe } from "lucide-react";
import { cache, Suspense } from "react";
import { SiteNav } from "@/components/site/site-nav";
import { SiteFooter } from "@/components/site/site-footer";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ProfileMenu } from "@/components/entity/profile-menu";
import { PromoBanner } from "@/components/entity/promo-banner";
import { CatalogList } from "@/components/entity/catalog-list";
import { ArticleList } from "@/components/entity/article-list";
import { EntityLogo } from "@/components/entity/entity-logo";
import { FormList } from "@/components/entity/form-list";
import { RichText } from "@/components/entity/rich-text";
import { GalleryMosaic } from "@/components/entity/gallery-mosaic";
import { ShareButton } from "@/components/entity/share-button";
import { ContactPanel } from "@/components/entity/contact-panel";
import { ContactDock, ContactDockSpacer, dockActions } from "@/components/entity/contact-dock";
import { linkHref } from "@/lib/entity-links";
import { tintOrDefault } from "@/lib/tint-contrast";
import { ProfileEventTracker } from "@/components/entity/profile-event-tracker";
import { SponsoredSlot } from "@/components/ads/sponsored-slot";
import { getAreas, getPublicEntity } from "@/lib/api/directory";
import { areaPath, citiesOf } from "@/lib/directory-area";
import { getPublicArticles } from "@/lib/api/public-articles";
import { getClientIp } from "@/lib/client-ip";
import { isNotFound } from "@/lib/api/client";
import { entityPreviewImages } from "@/lib/og/entity-preview";
import type { PublicEntity } from "@/lib/api/types";
import { openingHoursSchema } from "@/lib/opening-hours";
import { siteUrl } from "@/lib/site-url";
import { safeJsonLd } from "@/lib/json-ld";

/** Pratinjau: tiga artikel terbaru di profil, sisanya di `/artikel`. */
const ARTICLE_PREVIEW_COUNT = 3;

/**
 * Profil entitas publik — `flocity.id/<kategori>/<slug>` (PRD §5.4). Tidak
 * ada `generateStaticParams`: entitas baru terus dibuat lewat dashboard,
 * jadi rute dirender per permintaan (Next.js 16 cacheComponents merender
 * path yang tak terdaftar di request time — lihat laporan). Seluruh
 * halaman tetap server component; tidak ada "use client" sama sekali di
 * sini karena tidak ada interaksi.
 *
 * 404 (bukan 403) untuk entitas yang belum terpublikasi — itu keputusan
 * kebocoran informasi API, bukan pilihan di sini (docs/api-contract.md §2).
 *
 * `instant = false`: tidak ada `generateStaticParams` untuk rute ini
 * (entitas terus bertambah lewat dashboard), jadi Next.js 16 Cache
 * Components tidak bisa memvalidasi navigasi instan ke slug yang belum
 * diketahui saat build. Opt-out ini resmi (bukan jalan pintas menghindari
 * validasi) — halaman tetap di-render di server, hanya navigasi ke
 * halaman ini tidak dijamin instan.
 */
export const instant = false;

/**
 * `cache()` dari React menyatukan panggilan `generateMetadata` dan panggilan
 * di body halaman dalam satu request yang sama jadi satu fetch ke API,
 * bukan dua — bukan mekanisme `use cache` Next.js (data ini spesifik per
 * request/per slug, bukan cross-request).
 */
const loadEntity = cache(async (slug: string): Promise<PublicEntity> => {
  try {
    return await getPublicEntity(slug);
  } catch (error) {
    if (isNotFound(error)) notFound();
    throw error;
  }
});

export async function generateMetadata(
  props: PageProps<"/[kategori]/[slug]">
): Promise<Metadata> {
  const { kategori, slug } = await props.params;
  const entity = await loadEntity(slug);

  // Kategori di URL harus sesuai kategori entitas — kalau tidak, jangan
  // berikan metadata/konten seolah URL ini benar (lihat guard 404 di body).
  if (entity.category.slug !== kategori) notFound();

  const title = entity.name;
  const description =
    entity.short_description ??
    `Profil ${entity.name} di Flocity: ${entity.category.name}.`;
  const canonicalPath = `/${entity.category.slug}/${entity.slug}`;

  return {
    title,
    description,
    alternates: { canonical: canonicalPath },
    openGraph: {
      title: `${title} | Flocity`,
      description,
      // Relatif; `metadataBase` di app/layout.tsx yang membuatnya absolut.
      // Base URL tidak pernah hardcode (CLAUDE.md "Alamat & lingkungan").
      url: canonicalPath,
      siteName: "Flocity",
      locale: "id_ID",
      type: "website",
      images: entityPreviewImages(entity),
    },
  };
}

export default async function EntityProfilePage(
  props: PageProps<"/[kategori]/[slug]">
) {
  const { kategori, slug } = await props.params;
  const entity = await loadEntity(slug);

  if (entity.category.slug !== kategori) notFound();

  // Pratinjau artikel — endpoint TERPISAH dari `getPublicEntity` (tidak
  // seperti `catalog`, artikel bukan bagian `EntityPublicResource`,
  // docs/phase4-progress.md Tahap 3). `clientIp` WAJIB diteruskan ke
  // limiter `public-articles`, sama alasan di `lib/api/public-articles.ts`.
  const clientIp = await getClientIp();
  const [articlesPreview, areas] = await Promise.all([
    getPublicArticles(entity.slug, 1, clientIp),
    // Hanya untuk tautan kota di jejak navigasi; gagal = tautannya tidak ada.
    getAreas().catch(() => []),
  ]);
  const city = citiesOf(areas, entity.category.slug).find((item) => item.name === entity.location?.regency);

  const shareUrl = siteUrl(`${entity.category.slug}/${entity.slug}`);

  const structuredData = {
    "@context": "https://schema.org",
    "@type": "Organization",
    name: entity.name,
    description: entity.short_description ?? undefined,
    url: shareUrl,
    address: entity.location
      ? {
          "@type": "PostalAddress",
          streetAddress: entity.location.address ?? undefined,
          addressLocality: entity.location.regency ?? undefined,
          addressRegion: entity.location.province ?? undefined,
          addressCountry: "ID",
        }
      : undefined,
    openingHoursSpecification: entity.opening_hours
      ? openingHoursSchema(entity.opening_hours.hours)
      : undefined,
  };

  const extraCategories = entity.extra_categories ?? [];
  const gallery = entity.gallery ?? [];
  const articles = articlesPreview.data.slice(0, ARTICLE_PREVIEW_COUNT);
  const hasMainContent =
    Boolean(entity.full_description) ||
    gallery.some((item) => item.url) || entity.catalog.length > 0 || articles.length > 0;
  const actions = dockActions(entity.links, entity.location);
  const website = entity.links.find((link) => link.type === "website");
  const websiteHref = website ? linkHref("website", website.value) : null;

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

          <div className="mx-auto max-w-[1280px] px-16 pb-12 max-[900px]:px-6 max-[900px]:pb-8">
            {/* `min-h-11` di tiap tautan: target sentuh ≥44px (diukur CDP di 390px). */}
            <nav
              aria-label="Jejak navigasi"
              className="mb-2 flex flex-wrap items-center text-fc-body-sm text-fc-muted"
            >
              <Link
                href="/direktori"
                className="inline-flex min-h-11 items-center hover:text-fc-primary"
              >
                Direktori
              </Link>
              <span className="mx-2">/</span>
              <Link
                href={areaPath(entity.category.slug)}
                className="inline-flex min-h-11 items-center hover:text-fc-primary"
              >
                {entity.category.name}
              </Link>
              {city && (
                <>
                  <span className="mx-2">/</span>
                  <Link
                    href={areaPath(entity.category.slug, city.slug)}
                    className="inline-flex min-h-11 items-center hover:text-fc-primary"
                  >
                    {city.name}
                  </Link>
                </>
              )}
            </nav>

            <ProfileCover entity={entity} />

            <div className="relative -mt-14 flex items-end justify-between pl-8 max-[900px]:-mt-10 max-[900px]:pl-4">
              <EntityLogo
                entity={entity}
                className="size-28 rounded-card border-4 border-fc-surface text-[44px] shadow-fc-float max-[900px]:size-20 max-[900px]:text-[32px]"
              />
              <ShareButton title={entity.name} url={shareUrl} className="min-[900px]:hidden" />
            </div>

            <div className="mt-5 flex flex-wrap items-end justify-between gap-x-10 gap-y-6">
              <div className="max-w-[720px]">
                <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[30px]">
                  {entity.name}
                </h1>
                {entity.verification_status === "verified" && (
                  <p className="mt-3 flex flex-wrap items-center gap-x-2.5 gap-y-1">
                    <Badge variant="ok">
                      <BadgeCheck className="size-3.5" aria-hidden />
                      Terverifikasi
                    </Badge>
                    <span className="text-fc-body-sm text-fc-muted">
                      Data dan dokumennya sudah diperiksa tim Flocity
                    </span>
                  </p>
                )}
                {entity.short_description && (
                  <p className="mt-3 max-w-[600px] text-fc-lead text-fc-ink-soft">
                    {entity.short_description}
                  </p>
                )}
                {extraCategories.length > 0 && (
                  <p className="mt-2 flex flex-wrap items-center gap-x-4 text-fc-body-sm text-fc-muted">
                    Juga di
                    {extraCategories.map((category) => (
                      <Link
                        key={category.slug}
                        href={areaPath(category.slug)}
                        className="inline-flex min-h-11 items-center font-medium text-fc-primary hover:underline"
                      >
                        {category.name}
                      </Link>
                    ))}
                  </p>
                )}
                {/* Ponsel: tombol khusus di sini, bukan di `ContactDock` yang
                    sudah berisi sampai tiga tombol. */}
                {entity.cta && (
                  <Button
                    size="lg"
                    className="mt-5 w-full min-[900px]:hidden"
                    render={<a href={entity.cta.url} target="_blank" rel="noopener noreferrer nofollow ugc" />}
                  >
                    {entity.cta.label}
                  </Button>
                )}
              </div>

              {/*
                Desktop saja. Di ponsel aksi yang sama hidup di `ContactDock`
                yang menempel di bawah layar — dua baris tombol identik dalam
                satu layar ponsel hanya memakan tempat.
              */}
              <div className="flex flex-wrap gap-2.5 max-[900px]:hidden">
                {entity.cta && (
                  <Button render={<a href={entity.cta.url} target="_blank" rel="noopener noreferrer nofollow ugc" />}>
                    {entity.cta.label}
                  </Button>
                )}
                {actions.map((action, index) => (
                  <Button
                    key={action.label}
                    variant={index === 0 && !entity.cta ? "default" : "outline"}
                    render={
                      <a
                        href={action.href}
                        data-track={action.track}
                        target={action.external ? "_blank" : undefined}
                        rel={action.external ? "noopener noreferrer" : undefined}
                      />
                    }
                  >
                    <action.icon aria-hidden />
                    {action.label === "Arah" ? "Petunjuk arah" : action.label}
                  </Button>
                ))}
                {websiteHref && (
                  <Button
                    variant="outline"
                    render={<a href={websiteHref} target="_blank" rel="noopener noreferrer" />}
                  >
                    <Globe aria-hidden />
                    Situs web
                  </Button>
                )}
                <ShareButton title={entity.name} url={shareUrl} />
              </div>
            </div>

            <ProfileMenu entity={entity} className="mt-8" />
          </div>
        </div>

        {entity.promo && (
          <div className="mx-auto max-w-[1280px] px-16 pb-12 max-[900px]:px-6 max-[900px]:pb-10">
            <PromoBanner promo={entity.promo} />
          </div>
        )}

        {/*
          Dua kolom di desktop: konten di kiri, "Lokasi & kontak" menempel di
          kanan. `aside` SENGAJA lebih dulu di DOM — di ponsel kolomnya jadi
          satu, dan alamat + nomor harus muncul sebelum galeri; di desktop
          grid memindahkannya ke kolom kanan.
        */}
        <div className="mx-auto grid max-w-[1280px] gap-12 px-16 pb-16 max-[900px]:gap-10 max-[900px]:px-6 max-[900px]:pb-12 min-[900px]:grid-cols-[minmax(0,1fr)_380px]">
          <aside className="flex flex-col gap-5 self-start min-[900px]:col-start-2 min-[900px]:row-start-1">
            <ContactPanel location={entity.location} links={entity.links} opening={entity.opening_hours} />
            <FormList
              forms={entity.forms ?? []}
              categorySlug={entity.category.slug}
              entitySlug={entity.slug}
            />
          </aside>

          <div className="flex min-w-0 flex-col gap-14 max-[900px]:gap-10 min-[900px]:col-start-1 min-[900px]:row-start-1">
            {entity.full_description && (
              <section aria-labelledby="tentang-heading">
                <h2 id="tentang-heading" className="text-[28px] font-bold tracking-[-0.8px] text-fc-ink">
                  Tentang
                </h2>
                <RichText html={entity.full_description} className="mt-4 max-w-[70ch]" />
              </section>
            )}
            <GalleryMosaic items={gallery} entityName={entity.name} />
            <CatalogList
              items={entity.catalog}
              layout={entity.catalog_layout}
              tint={entity.category.tint}
            />
            <ArticleList
              items={articles}
              total={articlesPreview.meta.total}
              categorySlug={entity.category.slug}
              entitySlug={entity.slug}
              layout={entity.article_layout}
              tint={entity.category.tint}
            />
            {!hasMainContent && (
              <p className="max-w-[60ch] text-fc-body text-fc-muted">
                Pengelola belum menambahkan foto, produk, atau artikel.
                {(entity.links.length > 0 || entity.location?.address) &&
                  " Hubungi langsung lewat kontak di halaman ini untuk informasi lebih lanjut."}
              </p>
            )}
          </div>
        </div>

        {/* Entitas berpaket bebas-iklan: API membalas daftar kosong dan slot
            tidak dirender — gerbangnya paket di server, bukan `if` di sini. */}
        <Suspense fallback={null}>
          <SponsoredSlot placement="profile" entitySlug={entity.slug} />
        </Suspense>

        {/*
          Daun client kecil, tidak membungkus apa pun: mencatat kunjungan dan
          klik (`data-track`) SETELAH hidrasi. Pencatatan sengaja
          dari klien — halaman ini ISR, jadi kode server hanya jalan saat
          regenerasi, bukan per pengunjung.
        */}
        <ProfileEventTracker slug={entity.slug} />

        {/*
          `<script>` biasa, BUKAN `next/script`.

          `next/script` menyuntikkan tag lewat JavaScript, jadi structured
          data-nya hanya ada di payload RSC dan tidak pernah muncul sebagai
          `<script type="application/ld+json">` di HTML mentah. Crawler yang
          tidak menjalankan JS tidak melihatnya sama sekali — dan structured
          data memang ditujukan ke crawler.

          Terbukti lewat `curl` ke halaman ter-build: dengan `next/script`,
          string `ld+json` hanya terbit di dalam blok RSC yang ter-escape.
        */}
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

/**
 * Cover unggahan pemilik (sudah `null` dari API kalau paketnya tidak
 * mencakup `custom_cover`), atau pita tint kategori yang lebih pendek.
 * Tint disimpan bersama baris kategori — bukan peta hardcode di sini.
 */
function ProfileCover({ entity }: { entity: PublicEntity }) {
  if (entity.cover) {
    return (
      <div className="relative h-80 overflow-hidden rounded-panel bg-fc-tint-default max-[900px]:h-44">
        <Image
          src={entity.cover.url}
          alt=""
          fill
          loading="eager"
          fetchPriority="high"
          sizes="(min-width: 1280px) 1152px, 100vw"
          className="object-cover"
        />
      </div>
    );
  }
  return (
    <div
      className="h-36 rounded-panel max-[900px]:h-24"
      style={{ backgroundColor: tintOrDefault(entity.category.tint) }}
    />
  );
}
