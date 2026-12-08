import { cacheLife, cacheTag } from "next/cache";
import { apiGet } from "@/lib/api/client";
import type { ApiResource, Category } from "@/lib/api/types";

/**
 * GET /api/categories — pohon kategori aktif, dikelola admin (PRD §5.2,
 * CLAUDE.md "daftar kategori tidak hardcode"). Dicache dengan `use cache`
 * karena isinya sama untuk semua pengunjung dan berubah jarang (admin saja
 * yang menulis), bukan karena datanya statis selamanya — `cacheTag`
 * memberi jalan invalidasi saat admin menambah kategori baru.
 */
export async function getCategories(): Promise<Category[]> {
  "use cache";
  cacheLife("hours");
  cacheTag("categories");

  const res = await apiGet<ApiResource<Category[]>>("/api/categories");
  return res.data;
}
