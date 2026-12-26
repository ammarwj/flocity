import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { GalleryManager, type GalleryUpgrade } from "@/components/dashboard/gallery-manager";
import { getEntity } from "@/lib/api/entities";
import { getPublicPlans } from "@/lib/api/plans";

export const metadata: Metadata = { title: "Galeri Entitas" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityGalleryPage(
  props: PageProps<"/dashboard/entitas/[ulid]/galeri">
) {
  return (
    <Suspense fallback={null}>
      <EntityGalleryContent params={props.params} />
    </Suspense>
  );
}

async function EntityGalleryContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/galeri">, "params">) {
  const { ulid } = await params;
  const entity = await getEntity(ulid);
  const upgrade = await findGalleryUpgrade(entity.gallery_limit);

  return (
    <div className="fc-page">
      <PageHeader
        title="Galeri"
        description="Foto yang tampil di profil publik. Foto pertama tampil paling besar."
      />
      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <GalleryManager entity={entity} upgrade={upgrade} />
      </div>
    </div>
  );
}

/**
 * Paket termurah yang memuat lebih banyak foto. Hanya ajakan: kalau daftar
 * paket gagal dibaca, galeri tetap terbuka tanpa ajakan itu.
 */
async function findGalleryUpgrade(currentLimit: number): Promise<GalleryUpgrade | null> {
  const plans = await getPublicPlans().catch(() => []);

  return (
    plans
      .map((plan) => ({
        name: plan.name,
        photos: Number(plan.features.find((f) => f.key === "gallery_max_photos" && f.enabled)?.value ?? 0),
        priceMonthly: plan.price_monthly,
      }))
      .filter((plan) => plan.photos > currentLimit && plan.priceMonthly > 0)
      .sort((a, b) => a.priceMonthly - b.priceMonthly)[0] ?? null
  );
}
