import type { MetadataRoute } from "next";
import { cacheLife, cacheTag } from "next/cache";
import { getAllPublishedEntities } from "@/lib/api/directory";

function getWebBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_WEB_BASE_URL;
  if (!baseUrl) {
    throw new Error(
      "NEXT_PUBLIC_WEB_BASE_URL belum di-set — lihat web/.env.example."
    );
  }
  return baseUrl;
}

/**
 * Sitemap dihasilkan dari API (CLAUDE.md "SEO" — daftar entitas tidak
 * hardcode), bukan ditulis statis. Profil Free tetap diindeks (PRD §19
 * poin 4) — tidak ada filter paket di sini, hanya `is_published` yang API
 * sudah tegakkan lewat `/api/directory`.
 */
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  "use cache";
  cacheLife("hours");
  cacheTag("sitemap");

  const baseUrl = getWebBaseUrl();
  const entities = await getAllPublishedEntities();

  const staticEntries: MetadataRoute.Sitemap = [
    { url: baseUrl, changeFrequency: "daily", priority: 1 },
    { url: `${baseUrl}/direktori`, changeFrequency: "daily", priority: 0.8 },
  ];

  const entityEntries: MetadataRoute.Sitemap = entities.map((entity) => ({
    url: `${baseUrl}/${entity.category.slug}/${entity.slug}`,
    lastModified: entity.published_at,
    changeFrequency: "weekly",
    priority: 0.6,
  }));

  return [...staticEntries, ...entityEntries];
}
