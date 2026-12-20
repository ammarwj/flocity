import Link from "next/link";
import { Button } from "@/components/ui/button";

/**
 * Hasil pencarian kosong di halaman publik (`/direktori`, `/layanan`).
 * Memberi arah, bukan hanya suasana: saran mengikuti filter yang sedang
 * aktif, dan tautannya dibangun di server (tidak menambah `"use client"`).
 *
 * "Hapus filter wilayah" mempertahankan kata kunci dan kategori, karena
 * yang paling sering terlalu sempit adalah wilayahnya. Kalau hanya
 * wilayah yang aktif, tautan itu sudah sama dengan halaman tanpa filter,
 * jadi tombol kedua tidak ditampilkan.
 */
export function EmptyResults({
  basePath,
  noun,
  emptyTitle,
  emptyText,
  q,
  category,
  hasRegion,
}: {
  basePath: string;
  /** Kata benda hasil: "layanan", "entitas". */
  noun: string;
  /** Saat tidak ada filter sama sekali dan tetap kosong. */
  emptyTitle: string;
  emptyText: string;
  q?: string;
  category?: string;
  hasRegion: boolean;
}) {
  const hasQuery = Boolean(q || category);

  if (!hasQuery && !hasRegion) {
    return (
      <Panel title={emptyTitle}>
        <p className="mt-2 max-w-[60ch] text-fc-body text-fc-muted">{emptyText}</p>
      </Panel>
    );
  }

  const keep = new URLSearchParams();
  if (q) keep.set("q", q);
  if (category) keep.set("category", category);
  const withoutRegion = `${basePath}${keep.toString() ? `?${keep}` : ""}`;

  const hint = hasRegion
    ? hasQuery
      ? `Tidak ada ${noun} dengan kata kunci atau kategori ini di wilayah yang dipilih. Coba perluas wilayah, atau hapus kata kunci.`
      : `Belum ada ${noun} yang tercatat di wilayah ini. Coba pilih wilayah yang lebih luas.`
    : "Coba kata kunci lain, atau pilih kategori yang berbeda.";

  return (
    <Panel title={`Tidak ada ${noun} yang cocok`}>
      <p className="mt-2 max-w-[60ch] text-fc-body text-fc-muted">{hint}</p>
      <div className="mt-5 flex flex-wrap gap-3">
        {hasRegion && <Button render={<Link href={withoutRegion} />}>Hapus filter wilayah</Button>}
        {hasQuery && (
          <Button variant="outline" render={<Link href={basePath} />}>
            Lihat semua {noun}
          </Button>
        )}
      </div>
    </Panel>
  );
}

function Panel({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <div className="rounded-card bg-fc-surface p-8 shadow-fc-card max-[900px]:p-6">
      <h2 className="text-fc-h3-card font-semibold text-fc-ink">{title}</h2>
      {children}
    </div>
  );
}
