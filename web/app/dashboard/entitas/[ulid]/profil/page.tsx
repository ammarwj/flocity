import type { Metadata } from "next";
import { Suspense } from "react";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { EditProfileForm } from "@/components/dashboard/edit-profile-form";
import { BrandMediaManager } from "@/components/dashboard/brand-media-manager";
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
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="profil" />
      </div>

      {/*
        Logo & cover di sini, bukan di Galeri: keduanya bagian kepala
        profil, seperti nama dan deskripsi di bawahnya — dan tidak ikut
        hitungan kuota foto galeri.
      */}
      <div className="mt-7 max-w-[760px] rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <BrandMediaManager entity={entity} />
      </div>

      <div className="mt-5 max-w-[760px] rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        {entity.can_edit ? (
          <EditProfileForm entity={entity} categories={categories} />
        ) : (
          <p className="text-fc-body text-fc-muted">
            Anda tidak memiliki izin untuk mengubah profil entitas ini.
          </p>
        )}
      </div>
    </div>
  );
}
