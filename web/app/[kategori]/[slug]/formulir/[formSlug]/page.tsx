import type { Metadata } from "next";
import { notFound } from "next/navigation";
import Image from "next/image";
import Link from "next/link";
import { BadgeCheck, ChevronLeft } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { dockActions } from "@/components/entity/contact-dock";
import type { PublicEntity } from "@/lib/api/types";
import { textColorForTint, tintOrDefault } from "@/lib/tint-contrast";
import { cache } from "react";
import { SiteNav } from "@/components/site/site-nav";
import { SiteFooter } from "@/components/site/site-footer";
import { PublicFormView } from "@/components/entity/public-form";
import { getPublicEntity } from "@/lib/api/directory";
import { getPublicForm } from "@/lib/api/public-forms";
import { getClientIp } from "@/lib/client-ip";
import { isNotFound } from "@/lib/api/client";
import { entityPreviewImages } from "@/lib/og/entity-preview";

/**
 * Halaman formulir publik — `flocity.id/<kategori>/<slug>/formulir/<formSlug>`
 * (Phase 4 Tahap 5). Server-rendered: judul, keterangan, dan SELURUH
 * isian ada di HTML sebelum hidrasi; hanya `PublicFormView` yang client
 * (state isian + kirim).
 *
 * 404 yang SAMA untuk entitas tidak ada/belum terbit, kategori URL
 * salah, formulir tidak ada/nonaktif/di luar batas paket, dan formulir
 * tanpa isian — tidak membocorkan ada-tidaknya entitas. `noindex`:
 * halaman ini alat, bukan konten; nilai SEO-nya ada di profil.
 *
 * `instant = false` — alasan sama dengan `app/[kategori]/[slug]/page.tsx`.
 */
export const instant = false;

const loadPage = cache(async (kategori: string, slug: string, formSlug: string) => {
  const clientIp = await getClientIp();
  try {
    const entity = await getPublicEntity(slug);
    if (entity.category.slug !== kategori) notFound();
    const form = await getPublicForm(entity.slug, formSlug, clientIp);
    if (form.fields.length === 0) notFound();
    return { entity, form };
  } catch (error) {
    if (isNotFound(error)) notFound();
    throw error;
  }
});

export async function generateMetadata(
  props: PageProps<"/[kategori]/[slug]/formulir/[formSlug]">
): Promise<Metadata> {
  const { kategori, slug, formSlug } = await props.params;
  const { entity, form } = await loadPage(kategori, slug, formSlug);

  const canonicalPath = `/${entity.category.slug}/${entity.slug}/formulir/${form.slug}`;
  return {
    title: `${form.name} - ${entity.name}`,
    description: form.description ?? `Isi formulir ${form.name} untuk ${entity.name}.`,
    alternates: { canonical: canonicalPath },
    openGraph: {
      url: canonicalPath,
      siteName: "Flocity",
      locale: "id_ID",
      type: "website",
      images: entityPreviewImages(entity),
    },
    robots: { index: false, follow: true },
  };
}

export default async function PublicFormPage(
  props: PageProps<"/[kategori]/[slug]/formulir/[formSlug]">
) {
  const { kategori, slug, formSlug } = await props.params;
  const { entity, form } = await loadPage(kategori, slug, formSlug);

  const profileHref = `/${entity.category.slug}/${entity.slug}`;
  const region = [entity.location?.regency, entity.location?.province].filter(Boolean).join(", ");
  const contact = dockActions(entity.links, null);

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

          <div className="mx-auto max-w-[1280px] px-16 pb-10 pt-2 max-[900px]:px-6 max-[900px]:pb-8">
            <Link
              href={profileHref}
              className="-ml-1 inline-flex min-h-11 items-center gap-1 text-fc-body-sm font-medium text-fc-muted hover:text-fc-primary"
            >
              <ChevronLeft className="size-4" aria-hidden />
              Profil {entity.name}
            </Link>

            <h1 className="mt-2 max-w-[700px] text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
              {form.name}
            </h1>
            {form.description && (
              <p className="mt-3 max-w-[540px] text-fc-lead text-fc-ink-soft">{form.description}</p>
            )}
          </div>
        </div>

        {/*
          Formulir di kiri, "Dikirim ke" di kanan. Kolom kanan menjawab
          pertanyaan pertama orang sebelum mengisi data pribadinya: ke
          siapa isian ini pergi. Di ponsel ia turun ke bawah formulir —
          formulir tetap hal pertama sesudah judul.
        */}
        <div className="mx-auto grid max-w-[1280px] items-start gap-8 px-16 pb-16 max-[900px]:px-6 max-[900px]:pb-12 min-[900px]:grid-cols-[minmax(0,680px)_340px] min-[900px]:justify-between">
          <div className="rounded-card bg-fc-surface p-8 shadow-fc-card max-[900px]:p-5">
            <PublicFormView
              entitySlug={entity.slug}
              entityName={entity.name}
              formSlug={form.slug}
              fields={form.fields}
              profileHref={profileHref}
            />
          </div>

          <aside aria-labelledby="penerima-heading" className="flex flex-col gap-5">
            <section className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
              <h2 id="penerima-heading" className="text-fc-body-sm text-fc-muted">
                Dikirim ke
              </h2>
              <Link href={profileHref} className="group mt-3 flex items-center gap-3">
                <EntityMark entity={entity} />
                <span className="min-w-0">
                  <span className="block text-fc-h3-card font-semibold text-fc-ink group-hover:text-fc-primary">
                    {entity.name}
                  </span>
                  <span className="block text-fc-body-sm text-fc-muted">
                    {region || entity.category.name}
                  </span>
                </span>
              </Link>
              {entity.verification_status === "verified" && (
                <Badge variant="ok" className="mt-4">
                  <BadgeCheck aria-hidden />
                  Terverifikasi
                </Badge>
              )}
            </section>

            {contact.length > 0 && (
              <section className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
                <h2 className="text-fc-body font-semibold text-fc-ink">Hubungi langsung</h2>
                <p className="mt-1 text-fc-body-sm text-fc-muted">Untuk pertanyaan sebelum mengisi formulir.</p>
                <div className="mt-4 flex flex-wrap gap-2.5">
                  {contact.map((action) => (
                    <Button
                      key={action.label}
                      variant="outline"
                      render={
                        <a
                          href={action.href}
                          target={action.external ? "_blank" : undefined}
                          rel={action.external ? "noopener noreferrer" : undefined}
                        />
                      }
                    >
                      <action.icon aria-hidden />
                      {action.label}
                    </Button>
                  ))}
                </div>
              </section>
            )}
          </aside>
        </div>
      </div>
      <SiteFooter />
    </>
  );
}

/** Logo 48px, atau huruf pertama di atas tint kategori. */
function EntityMark({ entity }: { entity: PublicEntity }) {
  const frame = "relative size-12 shrink-0 overflow-hidden rounded-icon";
  if (entity.logo) {
    return (
      <span className={frame}>
        <Image src={entity.logo.url} alt="" fill sizes="48px" className="object-cover" />
      </span>
    );
  }
  return (
    <span
      aria-hidden
      className={`${frame} grid place-items-center text-[20px] font-extrabold`}
      style={{ backgroundColor: tintOrDefault(entity.category.tint), color: textColorForTint(entity.category.tint) }}
    >
      {entity.name.trim().charAt(0).toUpperCase()}
    </span>
  );
}
