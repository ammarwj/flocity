import { apiGet } from "@/lib/api/client";
import { forwardedForHeader } from "@/lib/client-ip";
import type {
  ApiCollection,
  ApiResource,
  DirectoryEntity,
  PublicArticleDetail,
  PublicArticleSummary,
} from "@/lib/api/types";

/**
 * Artikel — PUBLIK, tanpa token (Phase 4 Tahap 3, docs/phase4-progress.md).
 * Cerminan `PublicArticleController`. Bersarang di bawah `/public` —
 * `/api/entities/{slug}/public/articles`, BUKAN `/api/entities/{slug}/articles`
 * (itu rute dashboard, lihat `lib/api/articles.ts`) — jangan "rapikan"
 * jadi satu bentuk, pemisahan path itu hasil perbaikan audit keamanan
 * (routes/api.php docblock).
 *
 * `clientIp` WAJIB diteruskan dari pemanggil (`getClientIp()`,
 * `lib/client-ip.ts`) — limiter `public-articles` di API per-IP, dan
 * tanpa header `X-Forwarded-For` yang benar, API hanya melihat IP proses
 * Next.js sendiri: SATU pengunjung memakai limitnya, SEMUA pengunjung
 * lain lewat web ikut terblokir (pelajaran audit Phase 3 temuan 2/9,
 * ditulis mengikat untuk tahap ini di docs/phase4-progress.md).
 *
 * Slug entitas lama diarsipkan tetap dilayani — `PublicArticleController`
 * membalas 301 ke slug entitas terkini DENGAN sisa path artikel utuh.
 * `fetch()` mengikuti redirect itu secara transparan (default
 * `redirect: "follow"`), sama seperti `getPublicEntity()` (lib/api/directory.ts)
 * tidak menangani redirect secara eksplisit — slug lama tetap membuka
 * artikel yang benar, hanya URL browser yang tidak ikut berubah (sama
 * perilakunya dengan profil entitas, bukan pola `layanan/[slug]` yang
 * punya `canonical_slug` eksplisit).
 */

export async function getPublicArticles(
  entitySlug: string,
  page: number,
  clientIp?: string | null
): Promise<ApiCollection<PublicArticleSummary>> {
  const qs = page > 1 ? `?page=${page}` : "";
  return apiGet<ApiCollection<PublicArticleSummary>>(
    `/api/entities/${entitySlug}/public/articles${qs}`,
    { headers: forwardedForHeader(clientIp ?? null) }
  );
}

/**
 * GET /api/entities/{slug}/public/articles/{articleSlug} — 404 kalau
 * `draft` ATAU di luar batas `articles_max` sesudah downgrade (kontrak
 * §2 `PublicArticleController::show()`) — pemanggil menangkap
 * `isNotFound` dan memanggil `notFound()` Next.js, sama pola dengan
 * `getPublicEntity()`.
 */
export async function getPublicArticle(
  entitySlug: string,
  articleSlug: string,
  clientIp?: string | null
): Promise<PublicArticleDetail> {
  const res = await apiGet<ApiResource<PublicArticleDetail>>(
    `/api/entities/${entitySlug}/public/articles/${articleSlug}`,
    { headers: forwardedForHeader(clientIp ?? null) }
  );
  return res.data;
}

/**
 * Seluruh artikel terbit, lintas SELURUH entitas terpublikasi, untuk
 * `app/sitemap.ts`. N+1 yang disengaja: tiap entitas punya endpoint
 * artikelnya sendiri, tidak ada endpoint gabungan (dan tidak boleh ada —
 * §0.0e, artikel TIDAK masuk pencarian/agregasi internal). Biaya ini
 * dicatat sebagai utang yang SAMA kelasnya dengan temuan `proxy.ts`
 * 2x panggilan per request di Phase 3 — dibiarkan sampai jumlah entitas
 * membuatnya terasa, bukan dioptimasi lebih dulu tanpa data.
 * `maxPagesPerEntity` membatasi biaya per entitas, sama alasan
 * `maxPages` di `getAllPublishedEntities()`.
 */
export async function getAllPublicArticlesForSitemap(
  entities: Pick<DirectoryEntity, "slug" | "category">[],
  maxPagesPerEntity = 5
): Promise<Array<{ categorySlug: string; entitySlug: string; articleSlug: string; publishedAt: string }>> {
  const result: Array<{ categorySlug: string; entitySlug: string; articleSlug: string; publishedAt: string }> = [];

  for (const entity of entities) {
    let page = 1;
    for (;;) {
      const batch = await getPublicArticles(entity.slug, page);
      for (const article of batch.data) {
        result.push({
          categorySlug: entity.category.slug,
          entitySlug: entity.slug,
          articleSlug: article.slug,
          publishedAt: article.published_at,
        });
      }
      const lastPage = Math.min(batch.meta.last_page, maxPagesPerEntity);
      if (page >= lastPage) break;
      page += 1;
    }
  }

  return result;
}
