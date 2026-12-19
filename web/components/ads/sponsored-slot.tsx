import Image from "next/image";
import { Badge } from "@/components/ui/badge";
import { ImpressionBeacon } from "@/components/ads/impression-beacon";
import { getAds } from "@/lib/api/ads";
import type { PublicAd } from "@/lib/api/types";
import { cn } from "@/lib/utils";

/**
 * SATU-SATUNYA tempat iklan digambar (docs/phase4-progress.md §0.7
 * poin 1). Slot iklan yang dirender tanpa komponen ini adalah
 * pelanggaran, dan itu yang diperiksa saat review.
 *
 * Aturan yang mengikat komponen ini:
 * - Label dirender dari `ad.label` milik API. Kata labelnya tidak pernah
 *   ditulis di web — satu sumber, tanpa pembaca kedua.
 * - Server component. Label ada di HTML mentah sebelum hidrasi
 *   (§0.7 poin 3); hanya `ImpressionBeacon` yang client, dan ia tidak
 *   merender teks apa pun.
 * - Tautan memakai `click_url` (API yang mengalihkan dan menghitung),
 *   termasuk untuk iklan ber-entitas. Web tidak pernah menyusun URL
 *   tujuan sendiri.
 * - Daftar kosong berarti slot TIDAK dirender sama sekali: bukan panel
 *   kosong, bukan placeholder, bukan heading tanpa isi.
 * - Slot terpisah dari hasil pencarian dan direktori — pemanggil
 *   menaruhnya di luar daftar, bukan di antara barisnya (keputusan user
 *   2026-12-17).
 */
export async function SponsoredSlot({
  placement,
  entitySlug,
  className,
}: {
  placement: PublicAd["placement"];
  /** Hanya bermakna untuk `placement="profile"`. */
  entitySlug?: string;
  /**
   * Penimpa jarak luar untuk pemanggil yang ritme section-nya berbeda
   * (beranda: 72px antar section, bukan 40px). Hanya tata letak luar —
   * kartu dan labelnya tidak bisa diubah dari sini.
   */
  className?: string;
}) {
  const ads = await getAds(placement, entitySlug);
  if (ads.length === 0) return null;

  return (
    <aside
      aria-label={ads[0].label}
      className={cn(
        "mx-auto flex max-w-[1280px] flex-col gap-4.5 px-16 pb-10 max-[900px]:px-6",
        className
      )}
    >
      {ads.map((ad) => (
        <SponsoredCard key={ad.id} ad={ad} />
      ))}
    </aside>
  );
}

function SponsoredCard({ ad }: { ad: PublicAd }) {
  const internal = ad.target.type === "entity";
  const destination = ad.target.type === "entity" ? ad.target.entity.name : ad.target.host;

  return (
    <article className="relative overflow-hidden rounded-card bg-fc-surface shadow-fc-card">
      <a
        href={ad.click_url}
        rel={internal ? "sponsored" : "sponsored noopener noreferrer"}
        target={internal ? undefined : "_blank"}
        className="block"
      >
        {ad.image && (
          <Image
            src={ad.image.url}
            alt=""
            width={ad.image.width}
            height={ad.image.height}
            // Server sudah mengonversi banner ke WebP terkompresi; optimizer
            // Next hanya menambah satu lompatan yang bisa gagal (di mesin
            // dev ini DNS R2 terselesaikan ke alamat privat dan optimizer
            // menolaknya dengan 400). Dimensi tetap dari API, layout stabil.
            unoptimized
            className="h-auto w-full"
          />
        )}
        <div className="flex flex-wrap items-center gap-x-3 gap-y-2 px-5 py-4">
          <Badge variant="sponsor">{ad.label}</Badge>
          <span className="min-w-0 flex-1 text-fc-h3-card font-semibold text-fc-ink">{ad.title}</span>
          {destination && (
            <span className="text-fc-body-sm text-fc-muted">
              {internal ? "Profil" : "Situs"} {destination}
            </span>
          )}
        </div>
      </a>
      <ImpressionBeacon adId={ad.id} url={ad.impression_url} />
    </article>
  );
}
