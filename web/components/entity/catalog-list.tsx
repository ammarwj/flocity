import Image from "next/image";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { formatRupiah } from "@/lib/utils";
import type { PublicCatalogItem } from "@/lib/api/types";

/**
 * Bagian katalog di profil publik entitas (Phase 4 Tahap 2,
 * docs/phase4-progress.md). Server component murni — nol "use client",
 * karena nol interaksi (tombol aksi adalah tautan biasa; CLAUDE.md
 * "halaman publik di-render di server").
 *
 * Array kosong berarti "belum ada item" ATAU "paket tidak mencakup
 * katalog" — API tidak membedakan keduanya untuk pemanggil publik
 * (lihat docblock `PublicEntity.catalog` di lib/api/types.ts), jadi
 * section ini TIDAK merender apa pun kalau kosong — bukan heading
 * "Katalog" tanpa isi.
 *
 * Satu daftar bercampur produk & layanan, dibedakan lewat badge — bukan
 * dua section terpisah. Alasan: urutan tampil (`sort_order`) adalah
 * SATU urutan yang pemiliknya atur di dashboard (termasuk urutan mana
 * yang tetap tampil sesudah downgrade, lihat Tahap 4 galeri lanjutan);
 * memisah jadi dua grid akan memutus urutan itu jadi dua urutan yang
 * tidak lagi mencerminkan pilihan pemiliknya.
 */
export function CatalogList({ items }: { items: PublicCatalogItem[] }) {
  if (items.length === 0) return null;

  return (
    <section
      aria-labelledby="katalog-heading"
      className="mx-auto max-w-[1280px] px-16 pb-10 max-[900px]:px-6"
    >
      <h2 id="katalog-heading" className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        Katalog
      </h2>
      <div className="mt-6 grid grid-cols-[repeat(auto-fit,minmax(250px,1fr))] gap-4.5">
        {items.map((item) => (
          <CatalogCard key={item.id} item={item} />
        ))}
      </div>
    </section>
  );
}

function CatalogCard({ item }: { item: PublicCatalogItem }) {
  return (
    <article className="overflow-hidden rounded-card bg-fc-surface shadow-fc-card">
      {/*
        `fill` + container berukuran tetap (bukan `width`/`height` di
        `Image`): API publik katalog tidak mengirim dimensi gambar
        (`PublicCatalogItem.image` hanya string URL, beda dari galeri
        yang punya `width`/`height` di `MediaItem`). Tinggi 130px adalah
        thumbnail kartu bergambar baku (skill design-system §5) — layout
        tetap tidak melompat karena kontainernya sudah berukuran pasti
        SEBELUM gambar termuat, bukan karena dimensi intrinsik gambar.
      */}
      <div className="relative h-[130px] w-full bg-fc-tint-default">
        {item.image ? (
          <Image src={item.image} alt={item.name} fill sizes="(min-width: 900px) 25vw, 50vw" className="object-cover" />
        ) : null}
      </div>
      <div className="flex flex-col gap-2 p-5">
        <div className="flex flex-wrap items-center gap-2">
          <Badge variant={item.type === "product" ? "default" : "outline"}>
            {item.type === "product" ? "Produk" : "Layanan"}
          </Badge>
          {!item.is_available && <Badge variant="outline">Tidak tersedia</Badge>}
        </div>
        <h3 className="text-fc-h3-card font-semibold text-fc-ink">{item.name}</h3>
        {item.description && (
          <p className="line-clamp-2 text-fc-body-sm text-fc-muted">{item.description}</p>
        )}
        {item.price !== null && (
          <p className="text-fc-body font-medium text-fc-ink">
            {formatRupiah(item.price)}
            {item.price_note && <span className="font-normal text-fc-muted"> · {item.price_note}</span>}
          </p>
        )}
        {item.cta && (
          <Button
            variant="outline"
            size="sm"
            className="mt-1 self-start"
            render={
              <a
                data-track="catalog"
                href={item.cta.url}
                target={item.cta.type === "call" ? undefined : "_blank"}
                rel={item.cta.type === "call" ? undefined : "noopener noreferrer"}
              />
            }
          >
            {item.cta.label}
          </Button>
        )}
      </div>
    </article>
  );
}
