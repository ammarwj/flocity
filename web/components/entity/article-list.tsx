import Image from "next/image";
import Link from "next/link";
import { formatTanggal } from "@/lib/utils";
import type { PublicArticleSummary } from "@/lib/api/types";

/**
 * Pratinjau artikel di profil publik (Phase 4 Tahap 3). Server component
 * murni. Baris, bukan grid kartu: di kolom utama profil yang selebar
 * ~760px tiga kartu berdampingan jadi sempit dan judulnya terpotong.
 *
 * Array kosong tidak merender section apa pun (sama alasan katalog).
 * Daftar lengkap + paginasi ada di `/<kategori>/<slug>/artikel`; tautan
 * "Lihat semua artikel" hanya muncul kalau total melebihi pratinjau.
 */
export function ArticleList({
  items,
  total,
  categorySlug,
  entitySlug,
}: {
  items: PublicArticleSummary[];
  total: number;
  categorySlug: string;
  entitySlug: string;
}) {
  if (items.length === 0) return null;

  return (
    <section aria-labelledby="artikel-heading">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 id="artikel-heading" className="text-[28px] font-bold tracking-[-0.8px] text-fc-ink">
          Artikel
        </h2>
        {total > items.length && (
          <Link
            href={`/${categorySlug}/${entitySlug}/artikel`}
            className="inline-flex min-h-11 items-center text-fc-body-sm font-semibold text-fc-primary hover:underline"
          >
            Lihat semua {total} artikel
          </Link>
        )}
      </div>
      <ul className="mt-5 flex flex-col gap-3">
        {items.map((article) => (
          <li key={article.id}>
            <Link
              href={`/${categorySlug}/${entitySlug}/artikel/${article.slug}`}
              data-track="article"
              className="flex gap-5 rounded-card bg-fc-surface p-3 pr-5 shadow-fc-card transition-transform duration-200 hover:-translate-y-0.5 max-[900px]:gap-4"
            >
              <div className="relative h-24 w-36 shrink-0 overflow-hidden rounded-icon bg-fc-tint-default max-[900px]:h-20 max-[900px]:w-24">
                {article.cover && (
                  <Image src={article.cover.url} alt="" fill sizes="144px" className="object-cover" />
                )}
              </div>
              <div className="min-w-0 self-center">
                <p className="text-fc-body-sm text-fc-muted">{formatTanggal(article.published_at)}</p>
                <h3 className="mt-0.5 text-fc-h3-card font-semibold text-fc-ink">{article.title}</h3>
                {article.excerpt && (
                  <p className="mt-1 line-clamp-2 text-fc-body-sm text-fc-muted max-[900px]:hidden">{article.excerpt}</p>
                )}
              </div>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  );
}
