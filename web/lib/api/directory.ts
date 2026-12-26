import { cacheLife, cacheTag } from "next/cache";
import { apiGet } from "@/lib/api/client";
import type { ApiCollection, ApiResource, PublicEntity } from "@/lib/api/types";
import type { DirectoryArea, DirectoryEntity, SponsoredEntity } from "@/lib/api/types";

export type DirectoryQuery = {
  q?: string;
  category?: string;
  province?: string;
  regency?: string;
  page?: number;
  per_page?: number;
};

function buildQuery(query: DirectoryQuery): string {
  const params = new URLSearchParams();
  if (query.q) params.set("q", query.q);
  if (query.category) params.set("category", query.category);
  if (query.province) params.set("province", query.province);
  if (query.regency) params.set("regency", query.regency);
  if (query.page && query.page > 1) params.set("page", String(query.page));
  if (query.per_page) params.set("per_page", String(query.per_page));
  const qs = params.toString();
  return qs ? `?${qs}` : "";
}

/**
 * GET /api/directory — daftar entitas terpublikasi, publik tanpa token.
 * Dipanggil langsung dari page (bukan "use cache") karena bergantung pada
 * `searchParams` per request — dibungkus `<Suspense>` di halaman pemanggil
 * (lihat app/direktori/page.tsx) supaya shell tetap bisa diprerender.
 */
export async function getDirectory(query: DirectoryQuery): Promise<ApiCollection<DirectoryEntity>> {
  return apiGet<ApiCollection<DirectoryEntity>>(`/api/directory${buildQuery(query)}`);
}

/**
 * Versi tersimpan untuk halaman per kota dan kategori. Kuncinya terbatas
 * (kategori, kota, dan halaman yang ada), tidak seperti pencarian, jadi
 * perayap yang membuka ratusan halaman ini tidak menghabiskan jatah API.
 */
export async function getAreaEntities(
  category: string | null,
  regency: string | null,
  page: number,
  per_page: number
): Promise<ApiCollection<DirectoryEntity>> {
  "use cache";
  cacheLife("minutes");
  cacheTag("directory-areas");

  return getDirectory({ category: category ?? undefined, regency: regency ?? undefined, page, per_page });
}

export async function getAreas(): Promise<DirectoryArea[]> {
  "use cache";
  cacheLife("minutes");
  cacheTag("directory-areas");

  const res = await apiGet<ApiResource<DirectoryArea[]>>("/api/directory/areas");
  return res.data;
}

async function fetchFeatured(
  category: string,
  province: string | null,
  regency: string | null
): Promise<SponsoredEntity[]> {
  "use cache";
  cacheLife("minutes");
  cacheTag("directory-featured");

  const qs = buildQuery({ category, province: province ?? undefined, regency: regency ?? undefined });
  const res = await apiGet<ApiResource<SponsoredEntity[]>>(`/api/directory/featured${qs}`);
  return res.data;
}

/** "Pilihan di kategori ini". Gagal dimuat = kosong: baris tambahan tidak boleh menjatuhkan direktori. */
export async function getFeaturedInCategory(
  category: string,
  province?: string,
  regency?: string
): Promise<SponsoredEntity[]> {
  try {
    return await fetchFeatured(category, province ?? null, regency ?? null);
  } catch (error) {
    console.error("Pilihan kategori gagal dimuat", String(error));
    return [];
  }
}

/**
 * GET /api/entities/{slug}/public — profil publik satu entitas.
 * 404 kalau belum terpublikasi (docs/api-contract.md §6) — pemanggil
 * menangkap `isNotFound` dan memanggil `notFound()` Next.js.
 */
export async function getPublicEntity(slug: string): Promise<PublicEntity> {
  const res = await apiGet<ApiResource<PublicEntity>>(`/api/entities/${slug}/public`);
  return res.data;
}

/**
 * Mengambil seluruh halaman `/api/directory` untuk sitemap. Dibatasi
 * `maxPages` sebagai pengaman — direktori Phase 1 masih kecil, tapi ini
 * mencegah sitemap generation memanggil API tanpa henti kalau `meta.last_page`
 * pernah salah hitung di backend.
 */
export async function getAllPublishedEntities(maxPages = 50): Promise<DirectoryEntity[]> {
  const first = await getDirectory({ page: 1 });
  const entities = [...first.data];
  const lastPage = Math.min(first.meta.last_page, maxPages);

  for (let page = 2; page <= lastPage; page += 1) {
    const next = await getDirectory({ page });
    entities.push(...next.data);
  }

  return entities;
}

/**
 * Entitas terbaru untuk beranda — halaman pertama `/api/directory`
 * (urutan server: `published_at` terbaru), dipotong `limit`.
 *
 * Ini BUKAN "entitas pilihan": API belum punya konsep kurasi, jadi
 * section yang memakainya diberi judul sesuai isinya ("Baru di Flo
 * City"). Kalau nanti admin bisa memilih entitas unggulan, itu endpoint
 * baru, bukan menamai ulang daftar ini.
 *
 * Dicache (`"use cache"`, TTL menit), berbeda dari `getDirectory()`:
 * beranda adalah halaman terpanas, dan `/api/directory` berada di balik
 * limiter per-IP `public-services-search`. Tanpa cache setiap kunjungan
 * beranda membakar kuota itu; dengan cache, server Next memanggil API
 * sekali per jendela TTL. Entitas yang baru terbit muncul paling lambat
 * beberapa menit kemudian — itu harga yang wajar untuk daftar "terbaru".
 */
export async function getLatestEntities(limit = 4): Promise<DirectoryEntity[]> {
  "use cache";
  cacheLife("minutes");
  cacheTag("home-entities");

  const res = await getDirectory({ page: 1 });
  return res.data.slice(0, limit);
}
