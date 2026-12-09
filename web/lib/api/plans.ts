import { cacheLife, cacheTag } from "next/cache";
import { apiGet } from "@/lib/api/client";
import type { ApiResource, PublicPlan } from "@/lib/api/types";

/**
 * GET /api/plans — paket aktif untuk halaman harga publik, publik tanpa
 * token (docs/api-contract.md §6 "Publik", docs/phase2-progress.md Tahap 8
 * prasyarat). Dicache seperti `getCategories()` (lib/api/categories.ts):
 * sama untuk semua pengunjung, berubah hanya saat admin menulis lewat
 * `/admin/paket` — `revalidatePath`/`revalidateTag` di action admin itu
 * yang menjamin `/paket` berubah TANPA rebuild (CLAUDE.md "daftar paket,
 * harga ... tidak hardcode").
 */
export async function getPublicPlans(): Promise<PublicPlan[]> {
  "use cache";
  cacheLife("minutes");
  cacheTag("plans");

  const res = await apiGet<ApiResource<PublicPlan[]>>("/api/plans");
  return res.data;
}
