import type { Metadata } from "next";
import Image from "next/image";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Button } from "@/components/ui/button";
import { AccessDenied } from "@/components/admin/access-denied";
import { AdvertisementActions } from "@/components/admin/advertisement-actions";
import { AdvertisementBanner } from "@/components/admin/advertisement-banner";
import { AdvertisementForm } from "@/components/admin/advertisement-form";
import { AdvertisementStats } from "@/components/admin/advertisement-stats";
import { getAdvertisement, getAdvertisementStats, listAdvertisers } from "@/lib/api/admin-ads";
import { ApiError } from "@/lib/api/client";
import { PLACEMENT_LABEL } from "@/lib/ads-format";
import type {
  AdminAdvertisement,
  AdminAdvertisementStats,
  AdminAdvertiser,
} from "@/lib/api/admin-types";
import { PageHeader } from "@/components/shell/page-header";

export const instant = false;

export const metadata: Metadata = { title: "Ubah iklan" };

type LoadResult =
  | {
      kind: "ok";
      ad: AdminAdvertisement;
      advertisers: AdminAdvertiser[];
      stats: AdminAdvertisementStats | null;
    }
  | { kind: "forbidden" }
  | { kind: "not_found" };

/**
 * Iklan dimuat lebih dulu; pengiklan dan statistik hanya diminta kalau
 * `can_manage` (gerbang keduanya `ads.manage`). Admin yang hanya boleh
 * menayangkan (`ads.publish`) tetap membuka halaman ini dan melihat
 * status, jadwal, serta tombol Tayangkan/Jeda — bukan 403 untuk seluruh
 * halaman karena satu endpoint pendamping menolak.
 */
async function load(ulid: string): Promise<LoadResult> {
  let ad: AdminAdvertisement;
  try {
    ad = await getAdvertisement(ulid);
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return { kind: "forbidden" };
    if (error instanceof ApiError && error.status === 404) return { kind: "not_found" };
    throw error;
  }

  if (!ad.can_manage) return { kind: "ok", ad, advertisers: [], stats: null };

  const [advertisers, stats] = await Promise.all([listAdvertisers(), getAdvertisementStats(ulid)]);
  return { kind: "ok", ad, advertisers: advertisers.data, stats };
}

export default async function EditAdvertisementPage(props: PageProps<"/admin/iklan/[ulid]">) {
  const { ulid } = await props.params;
  const result = await load(ulid);

  if (result.kind === "not_found") notFound();

  if (result.kind === "forbidden") {
    return (
      <div className="fc-page">
        <PageHeader title="Ubah iklan" />
        <div className="mt-7">
          <AccessDenied message="Anda tidak berhak mengubah iklan." />
        </div>
      </div>
    );
  }

  const { ad, advertisers, stats } = result;

  return (
    <div className="fc-page">
      <PageHeader
        title={ad.title}
        description={[
          ad.owner_entity ? `Banner dari pemilik ${ad.owner_entity.name}` : ad.advertiser?.name,
          PLACEMENT_LABEL[ad.placement],
        ].filter(Boolean).join(", ")}
        actions={
          <Button variant="outline" render={<Link href="/admin/iklan" />}>
            Kembali ke Iklan
          </Button>
        }
      />

      <div className="mt-7 flex flex-col gap-6">
        <AdvertisementActions ad={ad} />

        {ad.can_manage ? (
          <>
            <AdvertisementBanner ad={ad} />
            <AdvertisementForm mode="edit" ad={ad} advertisers={advertisers} />
            {stats && <AdvertisementStats stats={stats} />}
          </>
        ) : (
          <>
          {ad.image && (
            // Penerbit harus melihat gambarnya sebelum menyetujui.
            <Image
              src={ad.image.url}
              alt={`Banner ${ad.title}`}
              width={ad.image.width}
              height={ad.image.height}
              unoptimized
              className="h-auto w-full rounded-card"
            />
          )}
          <p className="rounded-card bg-fc-surface p-6 text-fc-body text-fc-muted shadow-fc-card">
            Anda bisa menayangkan atau menjeda iklan ini, tetapi mengubah isi, banner, dan melihat
            statistiknya ditangani admin lain.
          </p>
          </>
        )}
      </div>
    </div>
  );
}
