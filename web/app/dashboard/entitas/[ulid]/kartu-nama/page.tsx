import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { BusinessCardEditor } from "@/components/dashboard/business-card-editor";
import { PageHeader } from "@/components/shell/page-header";
import { getBusinessCard } from "@/lib/api/business-card";
import { ApiError } from "@/lib/api/client";
import { getEntity } from "@/lib/api/entities";
import { getPlanOffer } from "@/lib/api/plan-offer";
import { BusinessCardSkeleton } from "@/components/dashboard/page-skeletons";

export const metadata: Metadata = { title: "Kartu Nama Entitas" };

/** Suspense boundary: lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityBusinessCardPage(props: PageProps<"/dashboard/entitas/[ulid]/kartu-nama">) {
  return (
    <div className="fc-page">
      <PageHeader
        title="Kartu nama"
        description="Pilih desain, atur isinya, lalu unduh berkas siap cetak ukuran 90 × 55 mm."
      />
      <Suspense fallback={<BusinessCardSkeleton />}>
        <EntityBusinessCardContent params={props.params} />
      </Suspense>
    </div>
  );
}

async function EntityBusinessCardContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/kartu-nama">, "params">) {
  const { ulid } = await params;
  const [entity, card] = await Promise.all([
    getEntity(ulid),
    getBusinessCard(ulid).catch((error: unknown) => {
      if (error instanceof ApiError && error.status === 403) return null;
      throw error;
    }),
  ]);
  const offer = await getPlanOffer(ulid, {
    featureKey: "business_card",
    limit: null,
    visible: card !== null && !card.meta.enabled,
  });

  return (
    <>
      {card ? (
        <>
          {!entity.is_published && (
            <p className="mt-7 rounded-float bg-fc-sponsor-bg px-4 py-3 text-fc-body-sm text-fc-sponsor-ink">
              Profil masih draf. QR Code di kartu belum bisa dibuka orang lain sampai profil{" "}
              <Link href={`/dashboard/entitas/${entity.id}`} className="font-semibold underline">
                dipublikasikan
              </Link>
              .
            </p>
          )}
          <BusinessCardEditor
            ulid={entity.id}
            initial={card.data}
            enabled={card.meta.enabled}
            limits={card.meta.fields}
            planName={entity.plan?.name}
            offer={offer}
          />
        </>
      ) : (
        <p className="mt-7 max-w-[60ch] rounded-card bg-fc-surface p-7 text-fc-body text-fc-muted shadow-fc-card">
          Anda tidak berhak mengelola kartu nama entitas ini. Minta pemilik memberi izin kelola profil.
        </p>
      )}
    </>
  );
}
