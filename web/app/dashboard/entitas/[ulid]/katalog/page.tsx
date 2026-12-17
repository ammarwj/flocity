import type { Metadata } from "next";
import { Suspense } from "react";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { CatalogManager } from "@/components/dashboard/catalog-manager";
import { getEntity } from "@/lib/api/entities";
import { listCatalogItems } from "@/lib/api/catalog";

export const metadata: Metadata = { title: "Katalog Entitas" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityCatalogPage(
  props: PageProps<"/dashboard/entitas/[ulid]/katalog">
) {
  return (
    <Suspense fallback={null}>
      <EntityCatalogContent params={props.params} />
    </Suspense>
  );
}

async function EntityCatalogContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/katalog">, "params">) {
  const { ulid } = await params;
  const [entity, items] = await Promise.all([getEntity(ulid), listCatalogItems(ulid)]);

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="katalog" />
      </div>

      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <CatalogManager ulid={entity.id} initialItems={items} />
      </div>
    </div>
  );
}
