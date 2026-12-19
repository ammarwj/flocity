import { cacheLife, cacheTag } from "next/cache";
import { apiGet } from "@/lib/api/client";
import type { ApiResource, Faq } from "@/lib/api/types";

/**
 * GET /api/faqs — publik tanpa token, dikelola admin lewat `/admin/faq`
 * (PRD §8.7, CLAUDE.md "FAQ tidak hardcode"). Dicache seperti
 * `getCategories()`: isinya sama untuk semua pengunjung dan hanya
 * berubah saat admin menulis — action di `app/admin/faq/actions.ts`
 * memanggil `updateTag("faqs")` supaya beranda ikut berubah tanpa
 * menunggu TTL.
 */
export async function getFaqs(): Promise<Faq[]> {
  "use cache";
  cacheLife("hours");
  cacheTag("faqs");

  const res = await apiGet<ApiResource<Faq[]>>("/api/faqs");
  return res.data;
}
