import Image from "next/image";
import { Button } from "@/components/ui/button";
import type { PublicPromo } from "@/lib/api/types";
import { formatTanggal } from "@/lib/utils";

/**
 * Banner promo milik pemilik profil. Tampil atau tidaknya (tanggal, paket)
 * sudah dijawab API. Dipakai juga sebagai pratinjau di dashboard.
 *
 * Gambar tidak pernah dipotong: tulisan di poster promo biasanya sampai ke
 * tepi. Gambar lebar tampil penuh di atas, gambar persegi atau tegak di samping.
 */
export function PromoBanner({ promo, compact = false }: { promo: PublicPromo; compact?: boolean }) {
  const { image } = promo;
  const wide = image !== null && (image.width ?? 2) >= (image.height ?? 1) * 2;
  const beside = image !== null && !wide && !compact;

  return (
    <section
      aria-label="Promo"
      className={`overflow-hidden rounded-card bg-fc-surface shadow-fc-card ${
        beside ? "min-[900px]:grid min-[900px]:grid-cols-[minmax(0,380px)_minmax(0,1fr)] min-[900px]:items-center" : ""
      }`}
    >
      {image && (
        <Image
          src={image.url}
          alt=""
          width={image.width ?? 1200}
          height={image.height ?? 400}
          // Sudah WebP seukuran tampilnya, dan pratinjau memakai `blob:`.
          unoptimized
          className={wide ? "h-auto w-full" : "max-h-[380px] w-full bg-fc-bg-hero object-contain"}
        />
      )}
      <div
        className={`flex flex-wrap items-center justify-between gap-x-8 gap-y-4 p-7 max-[900px]:p-5 ${
          beside ? "min-[900px]:flex-col min-[900px]:items-start min-[900px]:p-10" : ""
        }`}
      >
        <div className="min-w-0">
          <h2 className="text-[22px] leading-tight font-bold text-fc-ink [overflow-wrap:anywhere]">{promo.title}</h2>
          <p className="mt-1.5 text-fc-body-sm text-fc-muted">Berlaku sampai {formatTanggal(promo.ends_on)}</p>
        </div>
        {promo.url && (
          <Button
            variant="outline"
            render={<a href={promo.url} target="_blank" rel="noopener noreferrer nofollow ugc" />}
          >
            Lihat promo
          </Button>
        )}
      </div>
    </section>
  );
}
