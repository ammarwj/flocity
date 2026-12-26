import Image from "next/image";
import { ConciergeBellIcon, PackageIcon } from "lucide-react";
import { cn } from "@/lib/cn";
import { formatRupiah } from "@/lib/utils";
import { textColorForTint, tintOrDefault } from "@/lib/tint-contrast";
import type { ProfileLayout, PublicCatalogItem } from "@/lib/api/types";

/**
 * Katalog di profil publik (Phase 4 Tahap 2). Dua bentuk, dipilih pengelola
 * entitas di dashboard:
 *
 * - `list`: papan menu. Nama, garis titik-titik, harga. Menjawab "ada apa
 *   saja" dan "berapa" dalam satu pandangan.
 * - `grid`: foto lebih dulu, untuk barang yang dipilih dengan mata. Fotonya
 *   langsung di latar halaman tanpa kotak kartu, dan harga di atas nama
 *   supaya tidak tenggelam di bawah foto.
 *
 * Server component murni. Array kosong = "belum ada item" ATAU "paket
 * tidak mencakup katalog" (API tidak membedakan untuk publik), jadi tidak
 * ada heading tanpa isi. Satu daftar, satu urutan (`sort_order` pilihan
 * pemilik) — produk & layanan tidak dipisah jadi dua daftar.
 */
export function CatalogList({
  items,
  layout,
  tint,
}: {
  items: PublicCatalogItem[];
  layout?: ProfileLayout;
  tint?: string | null;
}) {
  if (items.length === 0) return null;

  return (
    <section aria-labelledby="katalog-heading">
      <h2 id="katalog-heading" className="text-[28px] font-bold tracking-[-0.8px] text-fc-ink">
        Produk & layanan
      </h2>
      {catalogLayoutFor(items, layout) === "grid" ? (
        <ul className="mt-5 grid grid-cols-2 gap-x-4 gap-y-8 sm:grid-cols-3 sm:gap-x-5">
          {items.map((item) => (
            <li key={item.id} className="min-w-0">
              <CatalogTileBody item={item} tint={tint} />
            </li>
          ))}
        </ul>
      ) : (
        <ul className="mt-3">
          {items.map((item) => (
            <CatalogRow key={item.id} item={item} />
          ))}
        </ul>
      )}
    </section>
  );
}

/**
 * Bentuk yang benar-benar dirender. Tanpa satu foto pun, `grid` hanya
 * deretan kotak kosong, jadi ia jatuh ke `list`. Dipakai dashboard juga,
 * supaya pratinjau dan petunjuknya tidak menghitung sendiri.
 */
export function catalogLayoutFor(
  items: { image: unknown }[],
  layout: ProfileLayout | undefined
): ProfileLayout {
  return layout === "grid" && items.some((item) => item.image) ? "grid" : "list";
}

function CatalogRow({ item }: { item: PublicCatalogItem }) {
  return (
    <li className="flex gap-4 border-b border-fc-line py-5 last:border-b-0">
      <CatalogRowBody item={item} />
    </li>
  );
}

/**
 * Isi satu baris papan menu, tanpa `<li>`-nya. Diekspor supaya dashboard
 * katalog (daftar + pratinjau di editor) memakai bentuk yang SAMA PERSIS
 * dengan profil publik — bukan salinan yang lama-lama menyimpang.
 * `blob:` dari berkas yang belum diunggah tidak bisa lewat optimizer Next.
 */
export function CatalogRowBody({ item }: { item: PublicCatalogItem }) {
  return (
    <>
      {item.image && (
        <div className={cn("relative size-18 shrink-0 overflow-hidden rounded-icon bg-fc-tint-default", !item.is_available && "opacity-60")}>
          <Image
            src={item.image}
            alt={item.name}
            fill
            sizes="72px"
            unoptimized={item.image.startsWith("blob:")}
            className="object-cover"
          />
        </div>
      )}
      <div className="min-w-0 flex-1">
        <div className="flex items-baseline gap-3">
          <h3 className={cn("text-fc-h3-card font-semibold text-fc-ink", !item.is_available && "text-fc-muted")}>
            {item.name}
          </h3>
          {item.price !== null && (
            <>
              <span aria-hidden className="min-w-6 flex-1 -translate-y-1 border-b-2 border-dotted border-fc-step" />
              <span className={cn("shrink-0 text-fc-h3-card font-bold text-fc-ink tabular-nums", !item.is_available && "text-fc-muted line-through")}>
                {formatRupiah(item.price)}
              </span>
            </>
          )}
        </div>
        {item.description && (
          <p className="mt-1 max-w-[60ch] text-fc-body text-fc-muted">{item.description}</p>
        )}
        <CatalogMeta item={item} />
      </div>
    </>
  );
}

/** Isi satu item bentuk foto. Juga dipakai pratinjau di editor dashboard. */
export function CatalogTileBody({ item, tint }: { item: PublicCatalogItem; tint?: string | null }) {
  const Icon = item.type === "service" ? ConciergeBellIcon : PackageIcon;

  return (
    <>
      <div
        className={cn("relative aspect-square overflow-hidden rounded-float bg-fc-tint-default", !item.is_available && "opacity-60")}
        // Tint kategori hanya untuk item tanpa foto; di balik foto yang masih
        // dimuat, tint pekat terlihat sebagai kotak berwarna sesaat.
        style={item.image ? undefined : { backgroundColor: tintOrDefault(tint) }}
      >
        {item.image ? (
          <Image
            src={item.image}
            alt={item.name}
            fill
            sizes="(min-width: 640px) 240px, 50vw"
            unoptimized={item.image.startsWith("blob:")}
            className="object-cover"
          />
        ) : (
          <Icon
            aria-hidden
            className="absolute inset-0 m-auto size-8 opacity-60"
            style={{ color: textColorForTint(tint) }}
          />
        )}
      </div>
      {/* Nama tetap lebih dulu di DOM; hanya letaknya yang di bawah harga. */}
      <div className="mt-3 flex flex-col">
        <h3
          className={cn(
            "text-fc-body font-semibold [overflow-wrap:anywhere]",
            item.is_available ? "text-fc-ink" : "text-fc-muted"
          )}
        >
          {item.name}
        </h3>
        {item.price !== null && (
          <p className="order-first flex flex-wrap items-baseline gap-x-2">
            <span
              className={cn(
                "text-fc-h3-card font-bold tabular-nums",
                item.is_available ? "text-fc-ink" : "text-fc-muted line-through"
              )}
            >
              {formatRupiah(item.price)}
            </span>
            {item.price_note && <span className="text-fc-body-sm text-fc-muted">{item.price_note}</span>}
          </p>
        )}
        {item.description && (
          <p className="mt-1 line-clamp-2 text-fc-body-sm text-fc-muted">{item.description}</p>
        )}
        {/* Keterangan harga sudah menempel di harganya, kalau harganya ada. */}
        <CatalogMeta item={item.price !== null ? { ...item, price_note: null } : item} />
      </div>
    </>
  );
}

function CatalogMeta({ item }: { item: PublicCatalogItem }) {
  if (!item.price_note && item.type !== "service" && item.is_available && !item.cta) return null;
  const external = item.cta?.type !== "call";

  return (
    <div className="mt-1 flex flex-wrap items-center gap-x-4 text-fc-body-sm text-fc-muted">
      {!item.is_available && <span className="font-semibold text-fc-ink-soft">Sedang tidak tersedia</span>}
      {item.type === "service" && <span>Layanan</span>}
      {item.price_note && <span>{item.price_note}</span>}
      {item.cta && item.is_available && (
        <a
          data-track="catalog"
          href={item.cta.url}
          target={external ? "_blank" : undefined}
          rel={external ? "noopener noreferrer" : undefined}
          className="inline-flex min-h-11 items-center font-semibold text-fc-primary hover:underline"
        >
          {item.cta.label}
        </a>
      )}
    </div>
  );
}
