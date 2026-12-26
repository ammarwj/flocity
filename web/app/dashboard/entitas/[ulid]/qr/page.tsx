import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { siteUrl } from "@/lib/site-url";
import { Suspense } from "react";
import { Button } from "@/components/ui/button";
import { getEntity } from "@/lib/api/entities";
import { QrSkeleton } from "@/components/dashboard/page-skeletons";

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
    <div className="fc-page">
      <PageHeader
        title="QR Code"
        description="Cetak dan tempel di pintu, meja, atau brosur supaya warga langsung membuka profil Anda."
      />
      <Suspense fallback={<QrSkeleton />}>
        <EntityQrContent params={props.params} />
      </Suspense>
    </div>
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
  // Rumus alamat sama dengan `PublicPageStatus` di halaman Ringkasan.
  const profileAddress = entity.category
    ? siteUrl(`/${entity.category.slug}/${entity.slug}`)
    : null;

  return (
    <>
      {/*
        Kode di kiri, ke mana ia mengarah di kanan. Dulu satu kartu 420px
        dan sisa layar kosong; yang paling ingin diketahui pemilik sebelum
        mencetak adalah alamat tujuannya, jadi alamat itu yang mengisi kolom kedua.
      */}
      <div className="mt-7 grid items-start gap-5 lg:grid-cols-[minmax(0,340px)_minmax(0,1fr)]">
        <div className="flex flex-col items-center gap-5 rounded-card bg-fc-surface p-8 shadow-fc-card">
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

        <div className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">Mengarah ke</h2>
          {profileAddress ? (
            <p className="mt-2 text-fc-body font-medium break-all text-fc-primary-ink">
              {profileAddress}
            </p>
          ) : (
            <p className="mt-2 text-fc-body text-fc-muted">
              Pilih kategori di halaman Profil supaya alamat profil terbentuk.
            </p>
          )}
          <p className="mt-4 max-w-[70ch] text-fc-body text-fc-muted">
            QR Code ini selalu mengarah ke profil terbaru entitas Anda, termasuk setelah nama atau
            alamat URL berubah. Kode yang sudah dicetak tidak perlu dicetak ulang.
          </p>
          {!entity.is_published && (
            <p className="mt-4 rounded-float bg-fc-sponsor-bg px-4 py-3 text-fc-body-sm text-fc-sponsor-ink">
              Profil masih draf. Warga yang memindai kode ini belum bisa membukanya sampai profil
              dipublikasikan.
            </p>
          )}
        </div>
      </div>
    </>
  );
}
