import type { Metadata } from "next";
import { Suspense } from "react";
import { BannerManager } from "@/components/dashboard/banner-manager";
import { PageHeader } from "@/components/shell/page-header";
import { listBanners } from "@/lib/api/banners";
import { ApiError } from "@/lib/api/client";

export const metadata: Metadata = { title: "Iklan Entitas" };

/** Suspense boundary: lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityBannersPage(props: PageProps<"/dashboard/entitas/[ulid]/iklan">) {
  return (
    <Suspense fallback={null}>
      <EntityBannersContent params={props.params} />
    </Suspense>
  );
}

async function EntityBannersContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/iklan">, "params">) {
  const { ulid } = await params;
  const list = await listBanners(ulid).catch((error: unknown) => {
    if (error instanceof ApiError && error.status === 403) return null;
    throw error;
  });

  return (
    <div className="fc-page">
      <PageHeader
        title="Iklan"
        description="Banner bersponsor yang mengajak pengunjung Flocity membuka profil Anda."
      />
      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        {list ? (
          <BannerManager ulid={ulid} banners={list.data} limit={list.meta.limit} used={list.meta.used} />
        ) : (
          <p className="max-w-[60ch] text-fc-body text-fc-muted">
            Anda tidak berhak mengelola iklan entitas ini. Minta pemilik memberi izin kelola profil.
          </p>
        )}
      </div>
    </div>
  );
}
