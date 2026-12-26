import { cacheLife, cacheTag } from "next/cache";
import { apiGet } from "@/lib/api/client";
import { forwardedForHeader } from "@/lib/client-ip";
import type { ApiCollection, ApiResource, PublicService, PublicServiceCategory } from "@/lib/api/types";

export type PublicServiceListQuery = {
  q?: string;
  category?: string;
  emergency?: boolean;
  province?: string;
  regency?: string;
  district?: string;
  village?: string;
  page?: number;
  per_page?: number;
};

function buildQuery(query: PublicServiceListQuery): string {
  const params = new URLSearchParams();
  if (query.q) params.set("q", query.q);
  if (query.category) params.set("category", query.category);
  if (query.emergency) params.set("emergency", "1");
  if (query.province) params.set("province", query.province);
  if (query.regency) params.set("regency", query.regency);
  if (query.district) params.set("district", query.district);
  if (query.village) params.set("village", query.village);
  if (query.page && query.page > 1) params.set("page", String(query.page));
  if (query.per_page) params.set("per_page", String(query.per_page));
  const qs = params.toString();
  return qs ? `?${qs}` : "";
}

/**
 * GET /api/public-services — publik, tanpa token (docs/phase3-progress.md
 * Tahap 2). Dipanggil langsung dari page (bukan `"use cache"`) karena
 * bergantung pada `searchParams` per request — sama pola dengan
 * `getDirectory()` (lib/api/directory.ts). Dibungkus `<Suspense>` di
 * halaman pemanggil.
 */
export async function getPublicServices(
  query: PublicServiceListQuery,
  clientIp?: string | null
): Promise<ApiCollection<PublicService>> {
  return apiGet<ApiCollection<PublicService>>(`/api/public-services${buildQuery(query)}`, {
    headers: forwardedForHeader(clientIp ?? null),
  });
}

/**
 * GET /api/public-services/{slugOrUlid} — menerima slug aktif, slug
 * arsip, maupun ulid; membalas `canonical_slug` supaya pemanggil tahu
 * kapan harus mengalihkan (docs/phase3-progress.md §0.11). 404 kalau
 * belum terbit atau tidak dikenal.
 *
 * Sengaja TIDAK `"use cache"` — keputusan dalam scope Tahap 4: rencana
 * (docs/phase3-progress.md Tahap 4, bagian "Caching") mengusulkan ISR
 * pendek + `revalidateTag` saat admin publish/unpublish/verify, tapi
 * pemicu revalidate itu bagian Tahap 5 (dashboard admin) yang belum
 * dikerjakan. Tanpa pemicu itu, cache basi tidak punya jalan untuk
 * dibersihkan — dan nomor darurat yang basi lebih berbahaya daripada
 * halaman yang selalu di-fetch ulang. Dinamis penuh sekarang; beralih ke
 * `"use cache"` + `cacheTag` saat Tahap 5 mendarat dan bisa memanggil
 * `revalidateTag`.
 */
export async function getPublicService(slugOrUlid: string): Promise<PublicService> {
  const res = await apiGet<ApiResource<PublicService>>(`/api/public-services/${slugOrUlid}`);
  return res.data;
}

/**
 * GET /api/public-services/categories — dikelola admin (PRD §5.2, §8.7),
 * bukan daftar hardcode. `is_emergency` ikut di sini — satu-satunya cara
 * halaman darurat mengenali kategori darurat (§0.8). Cache serupa
 * `getCategories()` (lib/api/categories.ts): isinya sama untuk semua
 * pengunjung dan berubah jarang.
 */
export async function getPublicServiceCategories(): Promise<PublicServiceCategory[]> {
  "use cache";
  cacheLife("hours");
  cacheTag("public-service-categories");

  const res = await apiGet<ApiResource<PublicServiceCategory[]>>("/api/public-services/categories");
  return res.data;
}

/**
 * Mengambil seluruh halaman `/api/public-services` untuk sitemap.
 * Dibatasi `maxPages` sebagai pengaman, sama alasan dengan
 * `getAllPublishedEntities()` (lib/api/directory.ts).
 */
export async function getAllPublicServices(maxPages = 50): Promise<PublicService[]> {
  const first = await getPublicServices({ page: 1 });
  const services = [...first.data];
  const lastPage = Math.min(first.meta.last_page, maxPages);

  for (let page = 2; page <= lastPage; page += 1) {
    const next = await getPublicServices({ page });
    services.push(...next.data);
  }

  return services;
}

/**
 * Layanan darurat untuk panel beranda — halaman pertama `?emergency=1`,
 * dipotong `limit`. Beranda tidak tahu wilayah pengunjung, jadi panel ini
 * pintu masuk ke `/layanan/darurat` (yang punya filter wilayah), bukan
 * penggantinya.
 *
 * Dicache dengan tag `public-services-home`, dan berbeda dari alasan
 * `getPublicService()` tetap dinamis: di sini jalur invalidasinya ADA.
 * Setiap action admin yang mengubah layanan (`app/admin/layanan/actions.ts`:
 * ubah, hapus, publikasikan, tarik, verifikasi) memanggil
 * `updateTag("public-services-home")`, jadi nomor yang ditarik admin
 * hilang dari beranda segera, bukan sesudah TTL. TTL menit tetap ada
 * sebagai jaring kalau perubahan datang dari jalur lain.
 */
export async function getHomeEmergencyServices(limit = 4): Promise<PublicService[]> {
  "use cache";
  cacheLife("minutes");
  cacheTag("public-services-home");

  const res = await apiGet<ApiCollection<PublicService>>("/api/public-services?emergency=1");
  return res.data.slice(0, limit);
}
