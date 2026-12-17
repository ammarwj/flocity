import type { Metadata } from "next";
import { Suspense } from "react";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { Button } from "@/components/ui/button";
import { getEntity } from "@/lib/api/entities";

export const metadata: Metadata = { title: "QR Code Entitas" };

/**
 * QR Code — `<img>` native (bukan `next/image`): sumbernya Route Handler
 * biner `/api/entities/{ulid}/qr` yang bisa membalas SVG, dan `next/image`
 * tidak mengoptimasi SVG. Unduh lewat atribut `download` native browser,
 * bukan JS khusus — tautan langsung ke sumber yang sama.
 *
 * Suspense boundary — lihat docblock di `profil/page.tsx` untuk alasannya.
 */
export default function EntityQrPage(props: PageProps<"/dashboard/entitas/[ulid]/qr">) {
  return (
    <Suspense fallback={null}>
      <EntityQrContent params={props.params} />
    </Suspense>
  );
}

async function EntityQrContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/qr">, "params">) {
  const { ulid } = await params;
  const entity = await getEntity(ulid);
  const qrSrc = `/api/entities/${ulid}/qr`;
  // Tautan unduh membawa `download=1` supaya API mencatat satu "QR diunduh";
  // pratinjau <img> memakai `qrSrc` polos dan tidak terhitung.
  const qrDownloadHref = `${qrSrc}?download=1`;

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="qr" />
      </div>

      <div className="mt-7 flex max-w-[420px] flex-col items-center gap-5 rounded-card bg-fc-surface p-9 text-center shadow-fc-card">
        <p className="text-fc-body text-fc-muted">
          QR Code ini selalu mengarah ke profil terbaru entitas Anda, termasuk setelah nama atau
          URL berubah.
        </p>
        {/* eslint-disable-next-line @next/next/no-img-element */}
        <img
          src={qrSrc}
          alt={`QR Code profil ${entity.name}`}
          width={240}
          height={240}
          className="rounded-float border border-fc-line"
        />
        <Button render={<a href={qrDownloadHref} download={`qr-${entity.slug}.svg`} />}>
          Unduh QR Code
        </Button>
      </div>
    </div>
  );
}
