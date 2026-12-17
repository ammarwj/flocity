import Image from "next/image";
import Link from "next/link";
import { formatTanggal } from "@/lib/utils";
import type { PublicArticleSummary } from "@/lib/api/types";

/**
 * Pratinjau artikel di profil publik entitas (Phase 4 Tahap 3,
 * docs/phase4-progress.md). Server component murni — pola persis
 * `components/entity/catalog-list.tsx`: array kosong TIDAK merender
 * section apa pun (bukan heading "Artikel" tanpa isi), karena "belum
 * ada artikel" dan "paket tidak mencakup artikel" tidak dibedakan
 * pemanggil publik di sini — sama alasan `catalog`.
 *
 * Hanya menampilkan `total` di ringkasan dan maksimal `items.length`
 * kartu (dipotong SEBELUM dikirim ke sini oleh pemanggil, lihat
 * `app/[kategori]/[slug]/page.tsx`) — daftar LENGKAP + paginasi ada di
 * `/<kategori>/<slug>/artikel`, tautan "Lihat semua artikel" di sini
 * hanya tampil kalau total artikel melebihi yang dipratinjau.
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
    <section
      aria-labelledby="artikel-heading"
      className="mx-auto max-w-[1280px] px-16 pb-10 max-[900px]:px-6"
    >
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2
          id="artikel-heading"
          className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]"
        >
          Artikel
        </h2>
        {total > items.length && (
          <Link
            href={`/${categorySlug}/${entitySlug}/artikel`}
            className="inline-flex min-h-11 items-center text-fc-body-sm font-medium text-fc-primary hover:underline"
          >
            Lihat semua artikel
          </Link>
        )}
      </div>
      <div className="mt-6 grid grid-cols-[repeat(auto-fit,minmax(250px,1fr))] gap-4.5">
        {items.map((article) => (
          <article
            key={article.id}
            className="overflow-hidden rounded-card bg-fc-surface shadow-fc-card"
          >
            <Link href={`/${categorySlug}/${entitySlug}/artikel/${article.slug}`} data-track="article" className="block">
              <div className="relative h-[130px] w-full bg-fc-tint-default">
                {article.cover ? (
                  <Image
                    src={article.cover.url}
                    alt={article.title}
                    fill
                    sizes="(min-width: 900px) 25vw, 50vw"
                    className="object-cover"
                  />
                ) : null}
              </div>
              <div className="flex flex-col gap-2 p-5">
                <p className="text-fc-body-sm text-fc-muted">{formatTanggal(article.published_at)}</p>
                <h3 className="text-fc-h3-card font-semibold text-fc-ink">{article.title}</h3>
                {article.excerpt && (
                  <p className="line-clamp-2 text-fc-body-sm text-fc-muted">{article.excerpt}</p>
                )}
              </div>
            </Link>
          </article>
        ))}
      </div>
    </section>
  );
}
