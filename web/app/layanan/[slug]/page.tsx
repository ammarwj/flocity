import type { Metadata } from "next";
import { notFound, permanentRedirect } from "next/navigation";
import Link from "next/link";
import { cache } from "react";
import { SiteNav } from "@/components/site/site-nav";
import { SiteFooter } from "@/components/site/site-footer";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { resolveIcon } from "@/lib/icons";
import {
  directionsHref,
  formatVerifiedDate,
  operatingHoursRows,
  regionLabel,
} from "@/lib/layanan-format";
import { getPublicService } from "@/lib/api/public-services";
import { isNotFound } from "@/lib/api/client";
import type { PublicService } from "@/lib/api/types";
import { linkDisplay, linkHref } from "@/lib/entity-links";
import { siteUrl } from "@/lib/site-url";
import { safeJsonLd } from "@/lib/json-ld";
import { ReportIssueForm } from "@/components/layanan/report-issue-form";

/**
 * Detail layanan publik — `flocity.id/layanan/<slug>`. Pola sama dengan
 * `app/[kategori]/[slug]/page.tsx` (profil entitas): server component
 * murni, 404 (bukan 403) kalau belum terbit, `instant = false` karena
 * tidak ada `generateStaticParams` (layanan terus bertambah lewat
 * dashboard admin).
 *
 * TAMBAHAN yang entitas tidak punya: redirect slug lama (§0.11). API
 * menerima slug aktif MAUPUN yang diarsipkan dan selalu membalas
 * `slug`/`canonical_slug` — keduanya nilai yang SAMA (slug AKTIF model
 * yang ditemukan). Kalau slug di URL permintaan BERBEDA dari
 * `canonical_slug` yang API balas, URL ini slug lama — WEB yang
 * memutuskan 308 ke slug baru, API sendiri tidak redirect. Pola ini
 * disengaja konsisten dengan profil entitas: "jangan bikin pola kedua"
 * (docs/phase3-progress.md §0.11, Tahap 4).
 */
export const instant = false;

const loadService = cache(async (slugOrUlid: string): Promise<PublicService> => {
  try {
    return await getPublicService(slugOrUlid);
  } catch (error) {
    if (isNotFound(error)) notFound();
    throw error;
  }
});

export async function generateMetadata(
  props: PageProps<"/layanan/[slug]">
): Promise<Metadata> {
  const { slug } = await props.params;
  const service = await loadService(slug);

  // Slug lama: beri metadata yang menunjuk ke kanonik, bukan metadata
  // untuk URL yang akan dialihkan — crawler yang membaca `<head>` lebih
  // dulu sebelum mengikuti redirect tetap melihat canonical yang benar.
  const canonicalPath = `/layanan/${service.canonical_slug}`;
  const description = `${service.name}: ${service.phone}. Sumber: ${service.source}, diverifikasi ${formatVerifiedDate(service.last_verified_at)}.`;

  return {
    title: service.name,
    description,
    alternates: { canonical: canonicalPath },
    openGraph: {
      title: `${service.name} | Flocity`,
      description,
      url: canonicalPath,
      siteName: "Flocity",
      locale: "id_ID",
      type: "website",
    },
  };
}

export default async function PublicServicePage(props: PageProps<"/layanan/[slug]">) {
  const { slug } = await props.params;
  const service = await loadService(slug);

  if (slug !== service.canonical_slug) {
    permanentRedirect(`/layanan/${service.canonical_slug}`);
  }

  const Icon = resolveIcon(service.category?.icon);
  const region = regionLabel(service.region);
  const hoursRows = operatingHoursRows(service.operating_hours);

  const websiteHref = service.website_url ? linkHref("website", service.website_url) : null;

  const structuredData = {
    "@context": "https://schema.org",
    "@type": "Organization",
    name: service.name,
    description: service.description ?? undefined,
    telephone: service.phone,
    url: siteUrl(`layanan/${service.slug}`),
    sameAs: websiteHref ? [websiteHref] : undefined,
    address: service.address
      ? {
          "@type": "PostalAddress",
          streetAddress: service.address,
          addressLocality: service.region.regency?.name ?? undefined,
          addressRegion: service.region.province?.name ?? undefined,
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
            background: "linear-gradient(180deg, #E9F1FB 0%, #E9F1FB 72%, #F4F8FC 100%)",
          }}
        >
          <SiteNav />

          <div className="mx-auto max-w-[1280px] px-16 pb-14 pt-4 max-[900px]:px-6">
            <nav
              aria-label="Jejak navigasi"
              className="mb-4 flex items-center text-fc-body-sm text-fc-muted"
            >
              <Link href="/layanan" className="inline-flex min-h-11 items-center hover:text-fc-primary">
                Layanan Publik
              </Link>
              {service.category && (
                <>
                  <span className="mx-2">/</span>
                  <Link
                    href={`/layanan?category=${service.category.slug}`}
                    className="inline-flex min-h-11 items-center hover:text-fc-primary"
                  >
                    {service.category.name}
                  </Link>
                </>
              )}
            </nav>

            <div className="flex flex-wrap items-start justify-between gap-6">
              <div className="max-w-[700px]">
                <div className="flex items-center gap-2.5">
                  {/* eslint-disable-next-line react-hooks/static-components -- registry ikon dari data (lib/icons.ts), bukan komponen baru per render */}
                  <Icon aria-hidden="true" className="size-6 text-fc-primary" />
                  {service.category && <Badge>{service.category.name}</Badge>}
                </div>
                <h1 className="mt-3 text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink">
                  {service.name}
                </h1>
                {service.description && (
                  <p className="mt-3 max-w-[540px] text-fc-lead text-fc-muted">{service.description}</p>
                )}
              </div>

              <div className="flex flex-wrap gap-2.5">
                <Button variant="accent" render={<a href={`tel:${service.phone}`} />}>
                  Telepon {service.phone}
                </Button>
                {service.address && (
                  <Button
                    variant="outline"
                    render={
                      <a
                        href={directionsHref(service.address)}
                        target="_blank"
                        rel="noopener noreferrer"
                      />
                    }
                  >
                    Petunjuk arah
                  </Button>
                )}
              </div>
            </div>
          </div>
        </div>

        <div className="mx-auto grid max-w-[1280px] gap-5 px-16 py-10 md:grid-cols-2 max-[900px]:px-6">
          <section aria-labelledby="lokasi-heading" className="rounded-card bg-fc-surface p-7 shadow-fc-card">
            <h2 id="lokasi-heading" className="text-fc-h3-card font-semibold text-fc-ink">
              Lokasi
            </h2>
            {service.address || region ? (
              <dl className="mt-3 flex flex-col gap-1 text-fc-body text-fc-ink-soft">
                {service.address && <dd>{service.address}</dd>}
                {region && <dd>{region}</dd>}
              </dl>
            ) : (
              <p className="mt-3 text-fc-body text-fc-muted">Wilayah belum diisi untuk layanan ini.</p>
            )}
          </section>

          <section aria-labelledby="kontak-heading" className="rounded-card bg-fc-surface p-7 shadow-fc-card">
            <h2 id="kontak-heading" className="text-fc-h3-card font-semibold text-fc-ink">
              Kontak
            </h2>
            <ul className="mt-3 flex flex-col gap-2 text-fc-body text-fc-ink-soft">
              <li className="flex flex-wrap items-center gap-1">
                <span className="font-medium text-fc-ink">Telepon:</span>
                <a
                  href={`tel:${service.phone}`}
                  className="inline-flex min-h-11 items-center hover:text-fc-primary"
                >
                  {service.phone}
                </a>
              </li>
              {service.alt_phones && service.alt_phones.length > 0 && (
                <li className="flex flex-wrap items-center gap-x-1 gap-y-1">
                  <span className="font-medium text-fc-ink">Nomor lain:</span>
                  {service.alt_phones.map((altPhone) => (
                    // `inline-flex min-h-11` — CLAUDE.md "target sentuh ≥44px".
                    <a
                      key={altPhone}
                      href={`tel:${altPhone}`}
                      className="inline-flex min-h-11 items-center hover:text-fc-primary"
                    >
                      {altPhone}
                    </a>
                  ))}
                </li>
              )}
              {websiteHref && (
                <li className="flex flex-wrap items-center gap-1">
                  <span className="font-medium text-fc-ink">Situs web:</span>
                  <a
                    href={websiteHref}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-flex min-h-11 items-center [overflow-wrap:anywhere] hover:text-fc-primary"
                  >
                    {linkDisplay({ type: "website", value: websiteHref, label: null })}
                  </a>
                </li>
              )}
            </ul>
          </section>

          <section aria-labelledby="jam-heading" className="rounded-card bg-fc-surface p-7 shadow-fc-card">
            <h2 id="jam-heading" className="text-fc-h3-card font-semibold text-fc-ink">
              Jam Operasional
            </h2>
            {hoursRows.length > 0 ? (
              <dl className="mt-3 flex flex-col gap-1.5 text-fc-body text-fc-ink-soft">
                {hoursRows.map((row) => (
                  <div key={row.label} className="flex items-center justify-between gap-4">
                    <dt>{row.label}</dt>
                    <dd className="tabular-nums">{row.text}</dd>
                  </div>
                ))}
              </dl>
            ) : (
              <p className="mt-3 text-fc-body text-fc-muted">
                Jam operasional belum diisi untuk layanan ini.
              </p>
            )}
          </section>

          {/*
            Sumber + tanggal verifikasi — acceptance criteria, bukan
            hiasan (docs/phase3-progress.md §0.9, §0.10). Dicetak sebagai
            kalimat yang dibaca manusia, bukan metadata kecil di pojok.
            Tanggal lama TETAP tampil apa adanya — tidak ada pita
            peringatan umur (§0.10: "halaman kosong pasti tidak berguna").
          */}
          <section aria-labelledby="verifikasi-heading" className="rounded-card bg-fc-surface p-7 shadow-fc-card">
            <h2 id="verifikasi-heading" className="text-fc-h3-card font-semibold text-fc-ink">
              Sumber Data
            </h2>
            <p className="mt-3 text-fc-body text-fc-ink-soft">
              Sumber: {service.source} · Terakhir diverifikasi{" "}
              {formatVerifiedDate(service.last_verified_at)}
            </p>
          </section>
        </div>

        {/*
          Laporan warga — diletakkan di BAWAH seluruh info, bukan di hero
          dekat tombol Telepon (docs/phase3-progress.md Tahap 6, keputusan
          tata letak di `ReportIssueForm`). Dibungkus lebar konten yang
          sama (`max-w-[1280px]`) tapi TIDAK di dalam grid 2 kolom di
          atas — ia bukan salah satu kartu informasi, jadi tidak
          diperlakukan seperti itu secara visual.
        */}
        <div className="mx-auto max-w-[1280px] px-16 pb-10 max-[900px]:px-6">
          <ReportIssueForm slug={service.slug} />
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
