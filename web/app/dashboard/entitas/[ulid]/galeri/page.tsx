import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { GalleryManager } from "@/components/dashboard/gallery-manager";
import { getEntity } from "@/lib/api/entities";
import { getPlanOffer } from "@/lib/api/plan-offer";
import { GallerySkeleton } from "@/components/dashboard/page-skeletons";

export const metadata: Metadata = { title: "Galeri Entitas" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityGalleryPage(
  props: PageProps<"/dashboard/entitas/[ulid]/galeri">
) {
  return (
    <div className="fc-page">
      <PageHeader
        title="Galeri"
        description="Foto yang tampil di profil publik. Foto pertama tampil paling besar."
      />
      <Suspense fallback={<GallerySkeleton />}>
        <EntityGalleryContent params={props.params} />
      </Suspense>
    </div>
  );
}

async function EntityGalleryContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/galeri">, "params">) {
  const { ulid } = await params;
  const entity = await getEntity(ulid);
  const offer = await getPlanOffer(ulid, {
    featureKey: "gallery_max_photos",
    limit: entity.gallery_limit,
    // Galeri mengajak juga saat belum penuh.
    visible: true,
  });

  return (
    <>
      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <GalleryManager entity={entity} offer={offer} />
      </div>
    </>
  );
}
