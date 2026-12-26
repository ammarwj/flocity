import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { CatalogManager } from "@/components/dashboard/catalog-manager";
import { getEntity } from "@/lib/api/entities";
import { listCatalogItems } from "@/lib/api/catalog";
import { getPlanOffer } from "@/lib/api/plan-offer";
import { ListSkeleton } from "@/components/dashboard/page-skeletons";

export const metadata: Metadata = { title: "Katalog Entitas" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityCatalogPage(
  props: PageProps<"/dashboard/entitas/[ulid]/katalog">
) {
  return (
    <div className="fc-page">
      <PageHeader
        title="Katalog"
        description="Produk dan layanan yang tampil di profil publik."
      />
      <Suspense fallback={<ListSkeleton thumb />}>
        <EntityCatalogContent params={props.params} />
      </Suspense>
    </div>
  );
}

async function EntityCatalogContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/katalog">, "params">) {
  const { ulid } = await params;
  const [entity, items] = await Promise.all([getEntity(ulid), listCatalogItems(ulid)]);
  const offer = await getPlanOffer(ulid, {
    featureKey: "catalog_max_items",
    requires: "catalog",
    limit: entity.catalog_limit,
    visible: items.length >= entity.catalog_limit,
  });

  return (
    <>
      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <CatalogManager
          ulid={entity.id}
          initialItems={items}
          initialLayout={entity.catalog_layout}
          canManage={entity.can_manage_catalog}
          limit={entity.catalog_limit}
          planName={entity.plan?.name}
          offer={offer}
          tint={entity.category?.tint}
        />
      </div>
    </>
  );
}
