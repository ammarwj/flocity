import Image from "next/image";
import {
  ConciergeBellIcon,
  ExternalLinkIcon,
  MessageCircleIcon,
  PackageIcon,
  PhoneIcon,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/cn";
import { formatRupiah } from "@/lib/utils";
import { textColorForTint, tintOrDefault } from "@/lib/tint-contrast";
import type { CatalogCta, CatalogCtaType, ProfileLayout, PublicCatalogItem } from "@/lib/api/types";

/**
 * Katalog di profil publik (Phase 4 Tahap 2). Dua bentuk, dipilih pengelola
 * entitas di dashboard:
 *
 * - `list`: papan menu. Nama, garis titik-titik, harga. Menjawab "ada apa
 *   saja" dan "berapa" dalam satu pandangan.
 * - `grid`: foto lebih dulu, untuk barang yang dipilih dengan mata. Fotonya
 *   langsung di latar halaman tanpa kotak kartu.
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
        <ul className="mt-6 flex flex-col gap-8">
          {items.map((item) => (
            <li key={item.id} className="flex">
              <CatalogRowBody item={item} tint={tint} reservePhoto={items.some((other) => other.image)} />
            </li>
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

/** Garis titik-titik dari nama ke harga; hanya saat harga ada di kolom kanan. */
const LEADER = "hidden flex-1 -translate-y-1 border-b-2 border-dotted border-fc-step @md:block";

/**
 * Isi satu baris papan menu, tanpa `<li>`-nya. Diekspor supaya dashboard
 * katalog (daftar + pratinjau di editor) memakai bentuk yang SAMA PERSIS
 * dengan profil publik — bukan salinan yang lama-lama menyimpang.
 *
 * Kolom kanan khusus untuk membeli: harga, keterangannya, lalu tombol (atau
 * "Sedang tidak tersedia" di tempat yang sama). Lebarnya diukur dari wadah
 * (`@container`), bukan layar, karena pratinjau di editor sempit walau
 * layarnya lebar.
 *
 * `reservePhoto`: item lain di daftar ini berfoto, jadi item tanpa foto
 * memakai kotak tint supaya nama-namanya tetap segaris.
 */
export function CatalogRowBody({
  item,
  tint,
  reservePhoto = false,
}: {
  item: PublicCatalogItem;
  tint?: string | null;
  reservePhoto?: boolean;
}) {
  return (
    <div className="@container min-w-0 flex-1">
      <div className="flex gap-4 @md:gap-5">
        {(item.image || reservePhoto) && (
          <CatalogPhoto item={item} tint={tint} sizes="96px" className="size-18 shrink-0 rounded-icon @md:size-24" />
        )}
        <div className="grid min-w-0 flex-1 content-start @md:grid-cols-[minmax(0,1fr)_auto] @md:grid-rows-[auto_auto_1fr] @md:gap-x-3">
          <div className="flex min-w-0 items-baseline gap-3">
            <h3
              className={cn(
                "text-fc-h3-card font-semibold [overflow-wrap:anywhere]",
                item.is_available ? "text-fc-ink" : "text-fc-muted"
              )}
            >
              {item.name}
            </h3>
            {item.price !== null && (
              // `-mr-3` menutup jarak kolom: garisnya disambung di sel harga.
              <span aria-hidden className={cn(LEADER, "-mr-3 min-w-6")} />
            )}
          </div>
          {(item.price !== null || item.price_note) && (
            <p className="flex flex-wrap items-baseline gap-x-2 @md:col-start-2 @md:row-span-2 @md:row-start-1 @md:block">
              {item.price !== null && (
                <span className="flex items-baseline gap-3">
                  <span aria-hidden className={LEADER} />
                  <CatalogPrice item={item} />
                </span>
              )}
              {item.price_note && (
                <span className="text-fc-body-sm text-fc-muted @md:ml-auto @md:block @md:w-fit @md:max-w-50 @md:text-right">
                  {item.price_note}
                </span>
              )}
            </p>
          )}
          {item.description && (
            <p className="mt-1 max-w-[60ch] text-fc-body text-fc-muted @md:col-start-1 @md:row-span-2 @md:row-start-2">
              {item.description}
            </p>
          )}
          {!item.is_available ? (
            <p className="mt-2 text-fc-body-sm font-semibold text-fc-ink-soft @md:col-start-2 @md:row-start-3 @md:text-right">
              Sedang tidak tersedia
            </p>
          ) : (
            item.cta && (
              <Button
                variant="outline"
                render={<a {...ctaLinkProps(item.cta)} />}
                className="mt-3 h-auto min-h-11 max-w-full justify-self-start px-4 py-2 text-center whitespace-normal @md:col-start-2 @md:row-start-3 @md:mt-2 @md:max-w-55 @md:self-start @md:justify-self-end"
              >
                <CtaIcon type={item.cta.type} />
                {item.cta.label}
              </Button>
            )
          )}
        </div>
      </div>
    </div>
  );
}

function CtaIcon({ type }: { type: CatalogCtaType }) {
  if (type === "whatsapp") return <MessageCircleIcon aria-hidden />;
  if (type === "call") return <PhoneIcon aria-hidden />;
  return <ExternalLinkIcon aria-hidden />;
}

function ctaLinkProps(cta: CatalogCta) {
  const external = cta.type !== "call";
  return {
    "data-track": "catalog",
    href: cta.url,
    target: external ? "_blank" : undefined,
    rel: external ? "noopener noreferrer" : undefined,
  };
}

function CatalogPrice({ item }: { item: PublicCatalogItem }) {
  if (item.price === null) return null;
  return (
    <span
      className={cn(
        "text-fc-h3-card font-bold tabular-nums",
        item.is_available ? "text-fc-ink" : "text-fc-muted line-through"
      )}
    >
      {formatRupiah(item.price)}
    </span>
  );
}

/**
 * Tint kategori hanya untuk item tanpa foto: di balik foto yang masih
 * dimuat, tint pekat terlihat sebagai kotak berwarna sesaat. `blob:` dari
 * berkas yang belum diunggah tidak bisa lewat optimizer Next.
 */
function CatalogPhoto({
  item,
  tint,
  sizes,
  className,
}: {
  item: PublicCatalogItem;
  tint?: string | null;
  sizes: string;
  className: string;
}) {
  const Icon = item.type === "service" ? ConciergeBellIcon : PackageIcon;

  return (
    <div
      className={cn("relative overflow-hidden bg-fc-tint-default", className, !item.is_available && "opacity-60")}
      style={item.image ? undefined : { backgroundColor: tintOrDefault(tint) }}
    >
      {item.image ? (
        <Image
          src={item.image}
          alt={item.name}
          fill
          sizes={sizes}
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
  );
}

/**
 * Isi satu item bentuk foto. Juga dipakai pratinjau di editor dashboard.
 * Urutannya sama dengan `list`: nama, harga, penjelasan, tombol. Nama tepat
 * di bawah foto supaya segaris antar-item walau keterangan harganya panjang,
 * dan `mt-auto` menyejajarkan tombol di dasar baris.
 */
export function CatalogTileBody({ item, tint }: { item: PublicCatalogItem; tint?: string | null }) {
  return (
    <div className="flex h-full flex-col">
      <div className="relative">
        <CatalogPhoto
          item={item}
          tint={tint}
          sizes="(min-width: 640px) 240px, 50vw"
          className="aspect-square rounded-float"
        />
        {!item.is_available && (
          <span className="absolute bottom-2 left-2 rounded-pill bg-fc-surface px-2.5 py-1 text-fc-tag font-semibold text-fc-ink">
            Sedang tidak tersedia
          </span>
        )}
      </div>
      <h3
        className={cn(
          "mt-3 text-fc-h3-card font-semibold [overflow-wrap:anywhere]",
          item.is_available ? "text-fc-ink" : "text-fc-muted"
        )}
      >
        {item.name}
      </h3>
      {(item.price !== null || item.price_note) && (
        <p className="mt-0.5 flex flex-wrap items-baseline gap-x-2">
          <CatalogPrice item={item} />
          {item.price_note && <span className="text-fc-body-sm text-fc-muted">{item.price_note}</span>}
        </p>
      )}
      {item.description && (
        <p className="mt-1 line-clamp-2 text-fc-body-sm text-fc-muted">{item.description}</p>
      )}
      {item.cta && item.is_available && (
        <div className="mt-auto pt-3">
          <Button
            variant="outline"
            render={<a {...ctaLinkProps(item.cta)} />}
            className="h-auto min-h-11 w-full px-3 py-2 text-center whitespace-normal"
          >
            <CtaIcon type={item.cta.type} />
            {item.cta.label}
          </Button>
        </div>
      )}
    </div>
  );
}
