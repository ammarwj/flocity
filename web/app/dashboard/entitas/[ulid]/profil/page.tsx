import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { EditProfileForm } from "@/components/dashboard/edit-profile-form";
import { BrandMediaManager } from "@/components/dashboard/brand-media-manager";
import { CustomCtaForm } from "@/components/dashboard/custom-cta-form";
import { FullDescriptionForm } from "@/components/dashboard/full-description-form";
import { PromoForm } from "@/components/dashboard/promo-form";
import { getEntity } from "@/lib/api/entities";
import { getCategories } from "@/lib/api/categories";

export const metadata: Metadata = { title: "Profil Entitas" };

/**
 * Gated `can_edit` (EntityResource) — bukan dicek dari nama role. Isi
 * halaman dibungkus `<Suspense>`: `getEntity` membaca cookie httpOnly
 * (`apiFetchAuthed`), dan Next.js 16 cacheComponents mewajibkan akses
 * runtime seperti itu berada di dalam boundary supaya shell tetap bisa
 * diprerender (pola sama dengan `app/direktori/page.tsx`).
 */
export default function EntityProfilePage(
  props: PageProps<"/dashboard/entitas/[ulid]/profil">
) {
  return (
    <Suspense fallback={null}>
      <EntityProfileContent params={props.params} />
    </Suspense>
  );
}

async function EntityProfileContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/profil">, "params">) {
  const { ulid } = await params;
  const [entity, categories] = await Promise.all([getEntity(ulid), getCategories()]);

  return (
    <div className="fc-page">
      <PageHeader
        title="Profil"
        description="Yang dilihat warga di bagian atas profil publik."
      />
      {/*
        Logo & cover di sini, bukan di Galeri: keduanya bagian kepala
        profil, seperti nama dan deskripsi di bawahnya — dan tidak ikut
        hitungan kuota foto galeri.
      */}
      {/*
        Dua kolom di layar lebar: teks profil (yang paling sering diubah)
        di kolom utama, logo & cover di kolom samping. Dulu keduanya
        ditumpuk dalam kolom 760px dan separuh kanan layar kosong.
      */}
      <div className="mt-7 grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,440px)]">
        <div className="flex flex-col gap-5">
        <section
          aria-labelledby="profile-info-heading"
          className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5"
        >
          <h2 id="profile-info-heading" className="text-fc-h3-card font-semibold text-fc-ink">
            Informasi dasar
          </h2>
          <p className="mt-1 mb-6 text-fc-body-sm text-fc-muted">
            Yang dibaca warga pertama kali di direktori dan di profil Anda.
          </p>
          {entity.can_edit ? (
            <EditProfileForm entity={entity} categories={categories} />
          ) : (
            <p className="text-fc-body text-fc-muted">
              Anda tidak memiliki izin untuk mengubah profil entitas ini.
            </p>
          )}
        </section>
        {entity.can_edit && <FullDescriptionForm entity={entity} />}
        {entity.can_edit && <CustomCtaForm entity={entity} />}
        {entity.can_edit && <PromoForm entity={entity} />}
        </div>

        <div className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5 xl:sticky xl:top-6">
          <BrandMediaManager entity={entity} />
        </div>
      </div>
    </div>
  );
}
