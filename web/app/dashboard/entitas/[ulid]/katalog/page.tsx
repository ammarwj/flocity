import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { CatalogManager } from "@/components/dashboard/catalog-manager";
import { getEntity } from "@/lib/api/entities";
import { listCatalogItems } from "@/lib/api/catalog";
import { getPublicPlans } from "@/lib/api/plans";
import { cheapestUpgrade } from "@/lib/plan-upgrade";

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
  const [entity, items, plans] = await Promise.all([
    getEntity(ulid),
    listCatalogItems(ulid),
    // Hanya ajakan: kalau daftar paket gagal dibaca, halaman tetap terbuka.
    getPublicPlans().catch(() => []),
  ]);

  return (
    <div className="fc-page">
      <PageHeader
        title="Katalog"
        description="Produk dan layanan yang tampil di profil publik."
      />
      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <CatalogManager
          ulid={entity.id}
          initialItems={items}
          initialLayout={entity.catalog_layout}
          canManage={entity.can_manage_catalog}
          limit={entity.catalog_limit}
          planName={entity.plan?.name}
          upgrade={cheapestUpgrade(plans, "catalog_max_items", entity.catalog_limit, "catalog")}
          tint={entity.category?.tint}
        />
      </div>
    </div>
  );
}
