import type { DirectoryArea } from "@/lib/api/types";

/** Segmen kategori untuk "semua kategori di satu kota": `/direktori/semua/kota-kupang`. */
export const ALL_CATEGORIES = "semua";

/**
 * Halaman berisi satu entitas nyaris sama dengan profil entitas itu sendiri,
 * jadi baru ditawarkan ke mesin pencari mulai dari dua. Tetap bisa dibuka.
 */
const MIN_INDEXED = 2;

export function isIndexable(total: number): boolean {
  return total >= MIN_INDEXED;
}

export function areaPath(category: string | null, regencySlug?: string | null): string {
  if (!regencySlug) return category ? `/direktori/${category}` : "/direktori";
  return `/direktori/${category ?? ALL_CATEGORIES}/${regencySlug}`;
}

export function areaTitle(categoryName: string | null, regencyName: string | null): string {
  if (!regencyName) return categoryName ?? "Direktori Entitas";
  return categoryName ? `${categoryName} di ${regencyName}` : `Direktori ${regencyName}`;
}

/** Kota yang punya entitas di kategori ini (null = semua kategori), terbanyak dulu. */
export function citiesOf(areas: DirectoryArea[], category: string | null) {
  return areas
    .filter((area) => area.category === category && area.regency !== null)
    .map((area) => ({ ...area.regency!, total: area.total }));
}

/** Jumlah per slug kategori di satu kota (null = seluruh Indonesia). */
export function totalsByCategory(areas: DirectoryArea[], regencySlug: string | null): Map<string | null, number> {
  return new Map(
    areas
      .filter((area) => (area.regency?.slug ?? null) === regencySlug)
      .map((area) => [area.category, area.total])
  );
}

/** Alamat yang masuk sitemap; `/direktori` sendiri sudah ada di daftar tetapnya. */
export function indexableAreaPaths(areas: DirectoryArea[]): string[] {
  return areas
    .filter((area) => isIndexable(area.total) && (area.category !== null || area.regency !== null))
    .map((area) => areaPath(area.category, area.regency?.slug));
}
