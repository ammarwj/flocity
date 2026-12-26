import Image from "next/image";
import Link from "next/link";
import { NewspaperIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/cn";
import { formatTanggal } from "@/lib/utils";
import { textColorForTint, tintOrDefault } from "@/lib/tint-contrast";
import type { ProfileLayout, PublicArticleSummary } from "@/lib/api/types";

/**
 * Pratinjau artikel di profil publik (Phase 4 Tahap 3). Server component
 * murni. Bentuknya (`list` atau `grid`) dipilih pengelola di dashboard dan
 * berlaku juga di halaman `/artikel`, lewat `ArticleItems` yang sama.
 *
 * Array kosong tidak merender section apa pun (sama alasan katalog).
 * Daftar lengkap + paginasi ada di `/<kategori>/<slug>/artikel`. Tombol
 * "Lihat semua" ada sejak dua artikel, walau pratinjaunya sudah memuat
 * semuanya: orang mencari tombolnya, bukan menghitung kartunya.
 */
export function ArticleList({
  items,
  total,
  categorySlug,
  entitySlug,
  layout,
  tint,
}: {
  items: PublicArticleSummary[];
  total: number;
  categorySlug: string;
  entitySlug: string;
  layout?: ProfileLayout;
  tint?: string | null;
}) {
  if (items.length === 0) return null;

  return (
    <section aria-labelledby="artikel-heading">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 id="artikel-heading" className="text-[28px] font-bold tracking-[-0.8px] text-fc-ink">
          Artikel
        </h2>
        {total > 1 && (
          <Button variant="outline" render={<Link href={`/${categorySlug}/${entitySlug}/artikel`} />}>
            Lihat semua {total} artikel
          </Button>
        )}
      </div>
      <div className="mt-5">
        <ArticleItems
          items={items}
          basePath={`/${categorySlug}/${entitySlug}/artikel`}
          layout={layout}
          tint={tint}
          heading="h3"
        />
      </div>
    </section>
  );
}

/**
 * `heading` mengikuti tempatnya: `h3` di bawah judul "Artikel" pada profil,
 * `h2` di halaman `/artikel` yang judulnya sudah `h1`.
 */
export function ArticleItems({
  items,
  basePath,
  layout,
  tint,
  heading: Heading,
}: {
  items: PublicArticleSummary[];
  basePath: string;
  layout?: ProfileLayout;
  tint?: string | null;
  heading: "h2" | "h3";
}) {
  const grid = layout === "grid";
  // Tanpa satu sampul pun, pita sampul hanya kotak kosong berulang.
  const showCover = !grid || items.some((article) => article.cover);

  return (
    <ul
      className={
        grid
          ? "grid grid-cols-[repeat(auto-fill,minmax(210px,1fr))] gap-4.5"
          : "flex max-w-[900px] flex-col gap-3"
      }
    >
      {items.map((article) => (
        <li key={article.id}>
          <Link
            href={`${basePath}/${article.slug}`}
            data-track="article"
            className={cn(
              "rounded-card bg-fc-surface shadow-fc-card transition-transform duration-200 hover:-translate-y-0.5",
              grid ? "flex h-full flex-col overflow-hidden" : "flex gap-5 p-3 pr-5 max-[900px]:gap-4"
            )}
          >
            {showCover && (
              <div
                className={cn(
                  "relative shrink-0 overflow-hidden bg-fc-tint-default",
                  grid ? "aspect-[3/2] w-full" : "h-24 w-36 rounded-icon max-[900px]:h-20 max-[900px]:w-24"
                )}
                style={article.cover ? undefined : { backgroundColor: tintOrDefault(tint) }}
              >
                {article.cover ? (
                  <Image
                    src={article.cover.url}
                    alt=""
                    fill
                    sizes={grid ? "(min-width: 640px) 360px, 100vw" : "144px"}
                    className="object-cover"
                  />
                ) : (
                  <NewspaperIcon
                    aria-hidden
                    className="absolute inset-0 m-auto size-7 opacity-60"
                    style={{ color: textColorForTint(tint) }}
                  />
                )}
              </div>
            )}
            <div className={cn("min-w-0", grid ? "p-5" : "self-center")}>
              <p className="text-fc-body-sm text-fc-muted">{formatTanggal(article.published_at)}</p>
              <Heading className="mt-0.5 text-fc-h3-card font-semibold text-fc-ink">{article.title}</Heading>
              {article.excerpt && (
                <p
                  className={cn(
                    "mt-1 line-clamp-2 text-fc-body-sm text-fc-muted",
                    !grid && "max-[900px]:hidden"
                  )}
                >
                  {article.excerpt}
                </p>
              )}
            </div>
          </Link>
        </li>
      ))}
    </ul>
  );
}
