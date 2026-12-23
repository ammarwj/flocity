import { cacheLife, cacheTag } from "next/cache";
import { apiGet } from "@/lib/api/client";
import type { ApiResource, FooterLink } from "@/lib/api/types";

/**
 * GET /api/footer-links: media sosial, kontak, dan tautan lain Flocity
 * di footer setiap halaman publik. Dikelola admin lewat
 * `/admin/tautan-footer`; action di sana memanggil
 * `updateTag("footer-links")` supaya footer ikut berubah tanpa menunggu
 * TTL (pola `getFaqs()`).
 */
export async function getFooterLinks(): Promise<FooterLink[]> {
  "use cache";
  cacheLife("hours");
  cacheTag("footer-links");

  const res = await apiGet<ApiResource<FooterLink[]>>("/api/footer-links");
  return res.data;
}
