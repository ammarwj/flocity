import { cacheLife, cacheTag } from "next/cache";
import { apiGet } from "@/lib/api/client";
import type { ApiResource, PublicAd } from "@/lib/api/types";

/**
 * GET /api/ads — slot iklan publik (Phase 4 Tahap 7). Tanpa token.
 *
 * Dicache `use cache` (menit), bukan per pengunjung: isinya sama untuk
 * semua orang, dan iklan yang masa tayangnya baru habis memang sempat
 * terlihat sebentar — klik padanya tetap dialihkan tanpa dihitung
 * (tenggang di API, docs/phase4-progress.md §0.0g-5). Konsekuensi lain:
 * pemanggilan ini tidak membawa IP pengunjung, dan tidak perlu — ia
 * satu panggilan per slot per menit, bukan satu per pengunjung.
 *
 * Fungsi `use cache` DILEMPARI error kalau API gagal, dan error tidak
 * pernah masuk cache. `getAds()` di bawah menelannya jadi `[]`: iklan
 * adalah tambahan, bukan isi halaman — API iklan yang mati tidak boleh
 * menjatuhkan direktori atau profil entitas.
 */
async function fetchAds(placement: string, entity: string | null): Promise<PublicAd[]> {
  "use cache";
  cacheLife("minutes");
  cacheTag("ads");

  const qs = new URLSearchParams({ placement });
  if (entity) qs.set("entity", entity);

  const res = await apiGet<ApiResource<PublicAd[]>>(`/api/ads?${qs}`);
  return res.data;
}

export async function getAds(
  placement: PublicAd["placement"],
  entitySlug?: string
): Promise<PublicAd[]> {
  try {
    return await fetchAds(placement, placement === "profile" ? (entitySlug ?? null) : null);
  } catch (error) {
    console.error("Slot iklan gagal dimuat", placement, String(error));
    return [];
  }
}
