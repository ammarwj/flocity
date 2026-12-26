import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { EditLocationForm } from "@/components/dashboard/edit-location-form";
import { getEntity, getEntityLocation } from "@/lib/api/entities";
import { getProvinces } from "@/lib/api/regions";
import { LocationSkeleton } from "@/components/dashboard/page-skeletons";

export const metadata: Metadata = { title: "Lokasi Entitas" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityLocationPage(
  props: PageProps<"/dashboard/entitas/[ulid]/lokasi">
) {
  return (
    <div className="fc-page">
      <PageHeader
        title="Lokasi"
        description="Alamat dan wilayah. Warga memakai wilayah untuk menyaring direktori."
      />
      <Suspense fallback={<LocationSkeleton />}>
        <EntityLocationContent params={props.params} />
      </Suspense>
    </div>
  );
}

async function EntityLocationContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/lokasi">, "params">) {
  const { ulid } = await params;
  const [entity, location, provinces] = await Promise.all([
    getEntity(ulid),
    getEntityLocation(ulid),
    getProvinces(),
  ]);

  return (
    <>
      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        {entity.can_edit ? (
          <EditLocationForm ulid={entity.id} location={location} provinces={provinces} />
        ) : (
          <p className="text-fc-body text-fc-muted">
            Anda tidak memiliki izin untuk mengubah lokasi entitas ini.
          </p>
        )}
      </div>
    </>
  );
}
