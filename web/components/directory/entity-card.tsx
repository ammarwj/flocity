import Link from "next/link";
import { Badge } from "@/components/ui/badge";
import type { DirectoryEntity } from "@/lib/api/types";
import { tintOrDefault } from "@/lib/tint-contrast";

/**
 * Kartu entitas direktori — server component murni, tanpa interaksi.
 * Thumbnail memakai tint kategori flat (skill design-system §5 "kartu
 * bergambar": thumbnail tinggi 130px) karena logo/foto entitas belum
 * dibangun di scope ini (gallery ada di endpoint media, bukan di
 * `DirectoryEntity`, lihat docs/api-contract.md §6).
 *
 * Thumbnail sengaja tidak memuat teks. Sebelumnya nama kategori dicetak di
 * sana DAN sebagai badge di bawahnya — satu kartu menyebut "Bisnis dan
 * UMKM" dua kali, dan pengulangan itu yang membuat deret kartu terbaca
 * sebagai template. Badge adalah tempat kategori berbunyi (design-system
 * §5: badge adalah keterangan keadaan); plate-nya cukup menjadi warna.
 * Konsekuensi yang bagus: tidak perlu lagi menghitung warna teks yang
 * kontras di atas tint yang dipilih admin.
 */
export function EntityCard({ entity }: { entity: DirectoryEntity }) {
  return (
    <Link
      href={`/${entity.category.slug}/${entity.slug}`}
      className="group flex flex-col overflow-hidden rounded-card bg-fc-surface shadow-fc-card transition-transform duration-200 hover:-translate-y-1 focus-visible:-translate-y-1"
    >
      <div
        aria-hidden="true"
        className="h-[130px]"
        style={{ backgroundColor: tintOrDefault(entity.category.tint) }}
      />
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
          <Badge>{entity.category.name}</Badge>
          {entity.verification_status === "verified" && (
            <Badge variant="ok">Terverifikasi</Badge>
          )}
        </div>
      </div>
    </Link>
  );
}
