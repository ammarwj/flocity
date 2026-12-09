import type { Metadata } from "next";
import { Suspense } from "react";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { GalleryManager } from "@/components/dashboard/gallery-manager";
import { getEntity } from "@/lib/api/entities";

export const metadata: Metadata = { title: "Galeri Entitas" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityGalleryPage(
  props: PageProps<"/dashboard/entitas/[ulid]/galeri">
) {
  return (
    <Suspense fallback={null}>
      <EntityGalleryContent params={props.params} />
    </Suspense>
  );
}

async function EntityGalleryContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/galeri">, "params">) {
  const { ulid } = await params;
  const entity = await getEntity(ulid);

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="galeri" />
      </div>

      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <GalleryManager entity={entity} />
      </div>
    </div>
  );
}
