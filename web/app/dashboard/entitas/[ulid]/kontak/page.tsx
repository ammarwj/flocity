import type { Metadata } from "next";
import { Suspense } from "react";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { EditLinksForm } from "@/components/dashboard/edit-links-form";
import { getEntity, getEntityLinks } from "@/lib/api/entities";

export const metadata: Metadata = { title: "Kontak Entitas" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityLinksPage(
  props: PageProps<"/dashboard/entitas/[ulid]/kontak">
) {
  return (
    <Suspense fallback={null}>
      <EntityLinksContent params={props.params} />
    </Suspense>
  );
}

async function EntityLinksContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/kontak">, "params">) {
  const { ulid } = await params;
  const [entity, links] = await Promise.all([getEntity(ulid), getEntityLinks(ulid)]);

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="kontak" />
      </div>

      <div className="mt-7 max-w-[720px] rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        {entity.can_edit ? (
          <EditLinksForm ulid={entity.id} links={links} />
        ) : (
          <p className="text-fc-body text-fc-muted">
            Anda tidak memiliki izin untuk mengubah kontak entitas ini.
          </p>
        )}
      </div>
    </div>
  );
}
