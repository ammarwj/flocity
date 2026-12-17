import type { MetadataRoute } from "next";
import { cacheLife, cacheTag } from "next/cache";
import { getAllPublishedEntities } from "@/lib/api/directory";
import { getAllPublicServices } from "@/lib/api/public-services";
import { getAllPublicArticlesForSitemap } from "@/lib/api/public-articles";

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
  const [entities, services] = await Promise.all([
    getAllPublishedEntities(),
    getAllPublicServices(),
  ]);

  // Artikel — Phase 4 Tahap 3. N+1 disengaja (satu entitas, satu endpoint
  // artikel, nol endpoint gabungan — lihat docblock
  // `getAllPublicArticlesForSitemap`); dijalankan SETELAH `entities`
  // tersedia karena butuh daftar slug+kategori entitas yang sama.
  const articles = await getAllPublicArticlesForSitemap(entities);

  const staticEntries: MetadataRoute.Sitemap = [
    { url: baseUrl, changeFrequency: "daily", priority: 1 },
    { url: `${baseUrl}/direktori`, changeFrequency: "daily", priority: 0.8 },
    { url: `${baseUrl}/layanan`, changeFrequency: "daily", priority: 0.8 },
    // Layanan darurat adalah halaman yang paling sering dicari lewat
    // Google saat panik (brief Tahap 4) — priority tertinggi setelah
    // beranda.
    { url: `${baseUrl}/layanan/darurat`, changeFrequency: "daily", priority: 0.9 },
  ];

  const entityEntries: MetadataRoute.Sitemap = entities.map((entity) => ({
    url: `${baseUrl}/${entity.category.slug}/${entity.slug}`,
    lastModified: entity.published_at,
    changeFrequency: "weekly",
    priority: 0.6,
  }));

  // `last_verified_at` sebagai `lastModified` — layanan yang baru
  // diverifikasi admin memang "berubah" dari sudut pandang crawler,
  // walau nama/alamatnya sama (§0.9, §0.10: tanggal verifikasi
  // ditampilkan, bukan disembunyikan).
  const serviceEntries: MetadataRoute.Sitemap = services.map((service) => ({
    url: `${baseUrl}/layanan/${service.slug}`,
    lastModified: service.last_verified_at,
    changeFrequency: "weekly",
    priority: 0.6,
  }));

  const articleEntries: MetadataRoute.Sitemap = articles.map((article) => ({
    url: `${baseUrl}/${article.categorySlug}/${article.entitySlug}/artikel/${article.articleSlug}`,
    lastModified: article.publishedAt,
    changeFrequency: "monthly",
    priority: 0.5,
  }));

  return [...staticEntries, ...entityEntries, ...serviceEntries, ...articleEntries];
}
