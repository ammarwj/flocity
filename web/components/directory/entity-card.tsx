import Image from "next/image";
import Link from "next/link";
import { Badge } from "@/components/ui/badge";
import type { DirectoryEntity } from "@/lib/api/types";
import { tintOrDefault } from "@/lib/tint-contrast";

/**
 * Kartu entitas direktori — server component murni, tanpa interaksi.
 * Thumbnail 130px berisi cover entitas, atau tint kategori flat kalau
 * belum ada. `cover` sudah `null` dari API saat paketnya tidak mencakup
 * cover khusus, jadi tidak ada aturan paket di sini. Logo berada DI DALAM
 * thumbnail, tidak menumpang di tepinya: judul semua kartu dalam satu baris
 * tetap sejajar, dengan atau tanpa logo.
 *
 * Thumbnail sengaja tidak memuat teks. Sebelumnya nama kategori dicetak di
 * sana DAN sebagai badge di bawahnya — satu kartu menyebut "Bisnis dan
 * UMKM" dua kali, dan pengulangan itu yang membuat deret kartu terbaca
 * sebagai template. Badge adalah tempat kategori berbunyi (design-system
 * §5: badge adalah keterangan keadaan); plate-nya cukup menjadi warna.
 * Konsekuensi yang bagus: tidak perlu lagi menghitung warna teks yang
 * kontras di atas tint yang dipilih admin.
 */
export function EntityCard({
  entity,
  activeCategory,
  sponsorLabel,
}: {
  entity: DirectoryEntity;
  /** Kategori yang sedang disaring: kalau cocok lewat kategori tambahan, kartunya menyebutkannya. */
  activeCategory?: string;
  /** Dari API, untuk entitas yang tampil karena paketnya (PRD §5.5). */
  sponsorLabel?: string;
}) {
  const matchedExtra = entity.extra_categories?.find((category) => category.slug === activeCategory);
  const cover = entity.cover?.url;
  const logo = entity.logo?.url;

  return (
    <Link
      href={`/${entity.category.slug}/${entity.slug}`}
      className="group flex flex-col overflow-hidden rounded-card bg-fc-surface shadow-fc-card transition-transform duration-200 hover:-translate-y-1 focus-visible:-translate-y-1"
    >
      <div
        aria-hidden="true"
        className="relative h-[130px]"
        style={{ backgroundColor: tintOrDefault(entity.category.tint) }}
      >
        {cover && (
          <Image src={cover} alt="" fill sizes="(min-width: 640px) 400px, 100vw" className="object-cover" />
        )}
        {logo && (
          <div className="absolute bottom-4 left-5 size-14 overflow-hidden rounded-icon border-[3px] border-fc-surface bg-fc-surface shadow-fc-btn-outline">
            <Image src={logo} alt="" fill sizes="56px" className="object-cover" />
          </div>
        )}
      </div>
      <div className="flex flex-1 flex-col gap-3 p-5">
        <div>
          <h3 className="text-fc-h3-card font-semibold text-fc-ink">{entity.name}</h3>
          {entity.short_description && (
            <p className="mt-2 text-fc-body-sm text-fc-muted line-clamp-2">
              {entity.short_description}
            </p>
          )}
        </div>
        <div className="mt-auto flex flex-wrap items-center gap-1.5">
          {sponsorLabel && <Badge variant="sponsor">{sponsorLabel}</Badge>}
          <Badge>{entity.category.name}</Badge>
          {matchedExtra && <Badge>{matchedExtra.name}</Badge>}
          {entity.verification_status === "verified" && (
            <Badge variant="ok">Terverifikasi</Badge>
          )}
        </div>
      </div>
    </Link>
  );
}
