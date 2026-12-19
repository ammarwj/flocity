import type { Metadata } from "next";
import { notFound } from "next/navigation";
import Link from "next/link";
import { cache, Suspense } from "react";
import { SiteNav } from "@/components/site/site-nav";
import { SiteFooter } from "@/components/site/site-footer";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { CatalogList } from "@/components/entity/catalog-list";
import { ArticleList } from "@/components/entity/article-list";
import { FormList } from "@/components/entity/form-list";
import { ProfileEventTracker } from "@/components/entity/profile-event-tracker";
import { SponsoredSlot } from "@/components/ads/sponsored-slot";
import { getPublicEntity } from "@/lib/api/directory";
import { getPublicArticles } from "@/lib/api/public-articles";
import { getClientIp } from "@/lib/client-ip";
import { isNotFound } from "@/lib/api/client";
import type { PublicEntity } from "@/lib/api/types";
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
    `Profil ${entity.name} di Flo City — ${entity.category.name}.`;
  const canonicalPath = `/${entity.category.slug}/${entity.slug}`;

  return {
    title,
    description,
    alternates: { canonical: canonicalPath },
    openGraph: {
      title: `${title} | Flo City`,
      description,
      // Relatif; `metadataBase` di app/layout.tsx yang membuatnya absolut.
      // Base URL tidak pernah hardcode (CLAUDE.md "Alamat & lingkungan").
      url: canonicalPath,
      siteName: "Flo City",
      locale: "id_ID",
      type: "website",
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
  const articlesPreview = await getPublicArticles(entity.slug, 1, clientIp);

  const structuredData = {
    "@context": "https://schema.org",
    "@type": "Organization",
    name: entity.name,
    description: entity.short_description ?? undefined,
    url: siteUrl(`${entity.category.slug}/${entity.slug}`),
    address: entity.location
      ? {
          "@type": "PostalAddress",
          streetAddress: entity.location.address ?? undefined,
          addressLocality: entity.location.regency ?? undefined,
          addressRegion: entity.location.province ?? undefined,
          addressCountry: "ID",
        }
      : undefined,
  };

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

          <div className="mx-auto max-w-[1280px] px-16 pb-14 pt-4 max-[900px]:px-6">
            {/*
              `inline-flex min-h-11` di tiap tautan: CLAUDE.md "target sentuh
              ≥44px". Tinggi alami baris teks ini 16px — di ponsel dua tautan
              yang berdampingan sedekat itu saling tersenggol. Diukur lewat CDP
              di 390px, bukan ditaksir.
            */}
            <nav
              aria-label="Jejak navigasi"
              className="mb-4 flex items-center text-fc-body-sm text-fc-muted"
            >
              <Link
                href="/direktori"
                className="inline-flex min-h-11 items-center hover:text-fc-primary"
              >
                Direktori
              </Link>
              <span className="mx-2">/</span>
              <Link
                href={`/direktori?category=${entity.category.slug}`}
                className="inline-flex min-h-11 items-center hover:text-fc-primary"
              >
                {entity.category.name}
              </Link>
            </nav>

            <div className="flex flex-wrap items-start justify-between gap-6">
              <div className="max-w-[700px]">
                {/*
                  Kategori sudah berbunyi di jejak navigasi tepat di atas
                  baris ini, jadi badge kategori dihapus dari sini — ia
                  mengulang kata yang sama dua kali dalam jarak 40px.
                  Terverifikasi tetap: itu keadaan, bukan pengulangan, dan
                  tidak ada di tempat lain di halaman ini.
                */}
                {entity.verification_status === "verified" && (
                  <div className="mb-3">
                    <Badge variant="ok">Terverifikasi</Badge>
                  </div>
                )}
                <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink">
                  {entity.name}
                </h1>
                {entity.short_description && (
                  <p className="mt-3 max-w-[540px] text-fc-lead text-fc-muted">
                    {entity.short_description}
                  </p>
                )}
              </div>

              {hasContactableLink(entity.links) && (
                <div className="flex flex-wrap gap-2.5">
                  {entity.links
                    .filter((link) => isContactable(link.type))
                    .map((link) => (
                      <Button
                        key={link.type}
                        variant="outline"
                        render={<a data-track={trackTypeFor(link.type)} href={buildLinkHref(link.type, link.value)} target={isExternal(link.type) ? "_blank" : undefined} rel={isExternal(link.type) ? "noopener noreferrer" : undefined} />}
                      >
                        {linkLabel(link.type)}
                      </Button>
                    ))}
                </div>
              )}
            </div>
          </div>
        </div>

        {/*
          Dua kolom, bukan `1fr 320px` dengan satu section teks di kiri.

          `short_description` adalah satu-satunya teks naratif yang
          diterbitkan API untuk profil publik (docs/api-contract.md §4), dan
          ia sudah tampil sebagai lead di bawah nama. Section "Tentang" di
          bawahnya mencetak kalimat yang sama persis untuk kedua kalinya,
          dan karena kolom kirinya selebar 1fr, sisanya jadi pita kosong
          besar di 1280px — terlihat di tangkapan layar verifikasi.

          Kalau nanti ada `description` panjang yang terpisah dari
          `short_description`, "Tentang" kembali sebagai kolom kiri.
        */}
        <div className="mx-auto grid max-w-[1280px] gap-5 px-16 py-10 md:grid-cols-2 max-[900px]:px-6">
          <section aria-labelledby="lokasi-heading" className="rounded-card bg-fc-surface p-7 shadow-fc-card">
            <h2 id="lokasi-heading" className="text-fc-h3-card font-semibold text-fc-ink">
              Lokasi
            </h2>
            {entity.location ? (
              <dl className="mt-3 flex flex-col gap-1 text-fc-body text-fc-ink-soft">
                {entity.location.address && <dd>{entity.location.address}</dd>}
                <dd>
                  {[entity.location.regency, entity.location.province]
                    .filter(Boolean)
                    .join(", ")}
                </dd>
              </dl>
            ) : (
              <p className="mt-3 text-fc-body text-fc-muted">
                Pengelola belum mengatur lokasi untuk entitas ini.
              </p>
            )}
          </section>

          <section aria-labelledby="kontak-heading" className="rounded-card bg-fc-surface p-7 shadow-fc-card">
            <h2 id="kontak-heading" className="text-fc-h3-card font-semibold text-fc-ink">
              Kontak
            </h2>
            {entity.links.length > 0 ? (
              <ul className="mt-3 flex flex-col gap-2 text-fc-body text-fc-ink-soft">
                {entity.links.map((link) => (
                  <li key={link.type}>
                    <span className="font-medium text-fc-ink">{linkLabel(link.type)}: </span>
                    {link.value}
                  </li>
                ))}
              </ul>
            ) : (
              <p className="mt-3 text-fc-body text-fc-muted">
                Pengelola belum menambahkan kontak untuk entitas ini.
              </p>
            )}
          </section>
        </div>

        <FormList
          forms={entity.forms ?? []}
          categorySlug={entity.category.slug}
          entitySlug={entity.slug}
        />

        <CatalogList items={entity.catalog} />

        <ArticleList
          items={articlesPreview.data.slice(0, ARTICLE_PREVIEW_COUNT)}
          total={articlesPreview.meta.total}
          categorySlug={entity.category.slug}
          entitySlug={entity.slug}
        />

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
    </>
  );
}

/** Jenis kejadian analitik untuk tautan kontak; null = tidak dicatat. */
function trackTypeFor(type: string): "whatsapp" | "phone" | undefined {
  return type === "whatsapp" || type === "phone" ? type : undefined;
}

function isContactable(type: string): boolean {
  return type === "whatsapp" || type === "phone" || type === "website";
}

function isExternal(type: string): boolean {
  return type === "website";
}

function hasContactableLink(links: PublicEntity["links"]): boolean {
  return links.some((link) => isContactable(link.type));
}

function buildLinkHref(type: string, value: string): string {
  if (type === "whatsapp") return `https://wa.me/${value.replace(/[^0-9]/g, "")}`;
  if (type === "phone") return `tel:${value}`;
  return value;
}

function linkLabel(type: string): string {
  switch (type) {
    case "phone":
      return "Telepon";
    case "whatsapp":
      return "WhatsApp";
    case "website":
      return "Situs web";
    case "email":
      return "Email";
    case "instagram":
      return "Instagram";
    case "facebook":
      return "Facebook";
    default:
      return type;
  }
}
