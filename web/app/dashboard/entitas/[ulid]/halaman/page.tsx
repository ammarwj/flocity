import type { Metadata } from "next";
import { Suspense } from "react";
import { PageManager } from "@/components/dashboard/page-manager";
import { PageHeader } from "@/components/shell/page-header";
import { ApiError } from "@/lib/api/client";
import { getEntity } from "@/lib/api/entities";
import { listPages } from "@/lib/api/pages";
import { getPlanOffer } from "@/lib/api/plan-offer";
import { ListSkeleton } from "@/components/dashboard/page-skeletons";

export const metadata: Metadata = { title: "Halaman Entitas" };

/** Suspense boundary: lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityPagesPage(props: PageProps<"/dashboard/entitas/[ulid]/halaman">) {
  return (
    <div className="fc-page">
      <PageHeader
        title="Halaman"
        description="Halaman tambahan di profil publik, misalnya Tentang kami atau Fasilitas."
      />
      <Suspense fallback={<ListSkeleton thumb />}>
        <EntityPagesContent params={props.params} />
      </Suspense>
    </div>
  );
}

async function EntityPagesContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/halaman">, "params">) {
  const { ulid } = await params;
  const [entity, list] = await Promise.all([
    getEntity(ulid),
    listPages(ulid).catch((error: unknown) => {
      if (error instanceof ApiError && error.status === 403) return null;
      throw error;
    }),
  ]);
  const offer = await getPlanOffer(ulid, {
    featureKey: "subpages",
    limit: null,
    visible: list !== null && !list.meta.enabled,
  });

  return (
    <>
      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        {list ? (
          <PageManager
            ulid={entity.id}
            initialPages={list.data}
            enabled={list.meta.enabled}
            max={list.meta.max}
            planName={entity.plan?.name}
            offer={offer}
            publicBase={
              entity.is_published && entity.category ? `/${entity.category.slug}/${entity.slug}/halaman` : null
            }
          />
        ) : (
          <p className="max-w-[60ch] text-fc-body text-fc-muted">
            Anda tidak berhak mengelola halaman entitas ini. Minta pemilik memberi izin kelola profil.
          </p>
        )}
      </div>
    </>
  );
}
