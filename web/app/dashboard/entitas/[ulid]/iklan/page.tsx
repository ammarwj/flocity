import type { Metadata } from "next";
import { Suspense } from "react";
import { BannerManager } from "@/components/dashboard/banner-manager";
import { PageHeader } from "@/components/shell/page-header";
import { listBanners } from "@/lib/api/banners";
import { ApiError } from "@/lib/api/client";
import { getEntity } from "@/lib/api/entities";
import { getPlanOffer } from "@/lib/api/plan-offer";
import { ListSkeleton } from "@/components/dashboard/page-skeletons";

export const metadata: Metadata = { title: "Iklan Entitas" };

/** Suspense boundary: lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityBannersPage(props: PageProps<"/dashboard/entitas/[ulid]/iklan">) {
  return (
    <div className="fc-page">
      <PageHeader
        title="Iklan"
        description="Banner bersponsor yang mengajak pengunjung Flocity membuka profil Anda."
      />
      <Suspense fallback={<ListSkeleton thumb />}>
        <EntityBannersContent params={props.params} />
      </Suspense>
    </div>
  );
}

async function EntityBannersContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/iklan">, "params">) {
  const { ulid } = await params;
  const [entity, list] = await Promise.all([
    getEntity(ulid),
    listBanners(ulid).catch((error: unknown) => {
      if (error instanceof ApiError && error.status === 403) return null;
      throw error;
    }),
  ]);
  const offer = await getPlanOffer(ulid, {
    featureKey: "sponsor_banners",
    limit: list?.meta.limit ?? 0,
    visible: list !== null && list.meta.used >= list.meta.limit,
  });

  return (
    <>
      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        {list ? (
          <BannerManager
            ulid={ulid}
            banners={list.data}
            limit={list.meta.limit}
            used={list.meta.used}
            planName={entity.plan?.name}
            offer={offer}
          />
        ) : (
          <p className="max-w-[60ch] text-fc-body text-fc-muted">
            Anda tidak berhak mengelola iklan entitas ini. Minta pemilik memberi izin kelola profil.
          </p>
        )}
      </div>
    </>
  );
}
