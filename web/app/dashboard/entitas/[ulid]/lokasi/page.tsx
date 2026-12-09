import type { Metadata } from "next";
import { Suspense } from "react";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { EditLocationForm } from "@/components/dashboard/edit-location-form";
import { getEntity, getEntityLocation } from "@/lib/api/entities";
import { getProvinces } from "@/lib/api/regions";

export const metadata: Metadata = { title: "Lokasi Entitas" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityLocationPage(
  props: PageProps<"/dashboard/entitas/[ulid]/lokasi">
) {
  return (
    <Suspense fallback={null}>
      <EntityLocationContent params={props.params} />
    </Suspense>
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
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="lokasi" />
      </div>

      <div className="mt-7 max-w-[640px] rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        {entity.can_edit ? (
          <EditLocationForm ulid={entity.id} location={location} provinces={provinces} />
        ) : (
          <p className="text-fc-body text-fc-muted">
            Anda tidak memiliki izin untuk mengubah lokasi entitas ini.
          </p>
        )}
      </div>
    </div>
  );
}
