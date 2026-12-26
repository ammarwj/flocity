import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { ArticleManager } from "@/components/dashboard/article-manager";
import { getEntity } from "@/lib/api/entities";
import { listArticles } from "@/lib/api/articles";
import { getPublicPlans } from "@/lib/api/plans";
import { cheapestUpgrade } from "@/lib/plan-upgrade";

export const metadata: Metadata = { title: "Artikel Entitas" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityArticlePage(
  props: PageProps<"/dashboard/entitas/[ulid]/artikel">
) {
  return (
    <Suspense fallback={null}>
      <EntityArticleContent params={props.params} />
    </Suspense>
  );
}

async function EntityArticleContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/artikel">, "params">) {
  const { ulid } = await params;
  const [entity, articles, plans] = await Promise.all([
    getEntity(ulid),
    listArticles(ulid),
    // Hanya ajakan: kalau daftar paket gagal dibaca, halaman tetap terbuka.
    getPublicPlans().catch(() => []),
  ]);

  return (
    <div className="fc-page">
      <PageHeader
        title="Artikel"
        description="Kabar dan tulisan yang tampil di profil publik."
      />
      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <ArticleManager
          ulid={entity.id}
          initialArticles={articles}
          initialLayout={entity.article_layout}
          canManage={entity.can_manage_articles}
          limit={entity.articles_limit}
          planName={entity.plan?.name}
          upgrade={cheapestUpgrade(plans, "articles_max", entity.articles_limit, "articles")}
          categorySlug={entity.category?.slug ?? null}
          entitySlug={entity.slug}
        />
      </div>
    </div>
  );
}
