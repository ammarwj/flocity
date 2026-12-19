import type { Metadata } from "next";
import { notFound } from "next/navigation";
import Link from "next/link";
import { cache } from "react";
import { SiteNav } from "@/components/site/site-nav";
import { SiteFooter } from "@/components/site/site-footer";
import { PublicFormView } from "@/components/entity/public-form";
import { getPublicEntity } from "@/lib/api/directory";
import { getPublicForm } from "@/lib/api/public-forms";
import { getClientIp } from "@/lib/client-ip";
import { isNotFound } from "@/lib/api/client";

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
    robots: { index: false, follow: true },
  };
}

export default async function PublicFormPage(
  props: PageProps<"/[kategori]/[slug]/formulir/[formSlug]">
) {
  const { kategori, slug, formSlug } = await props.params;
  const { entity, form } = await loadPage(kategori, slug, formSlug);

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
              <span className="text-fc-ink">Formulir</span>
            </nav>

            <h1 className="max-w-[700px] text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
              {form.name}
            </h1>
            {form.description && (
              <p className="mt-3 max-w-[540px] text-fc-lead text-fc-muted">{form.description}</p>
            )}
          </div>
        </div>

        <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
          <div className="max-w-[640px] rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
            <PublicFormView
              entitySlug={entity.slug}
              entityName={entity.name}
              formSlug={form.slug}
              fields={form.fields}
            />
          </div>
        </div>
      </div>
      <SiteFooter />
    </>
  );
}
