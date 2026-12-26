import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { ArticleManager } from "@/components/dashboard/article-manager";
import { getEntity } from "@/lib/api/entities";
import { listArticles } from "@/lib/api/articles";
import { getPlanOffer } from "@/lib/api/plan-offer";
import { ListSkeleton } from "@/components/dashboard/page-skeletons";

export const metadata: Metadata = { title: "Artikel Entitas" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityArticlePage(
  props: PageProps<"/dashboard/entitas/[ulid]/artikel">
) {
  return (
    <div className="fc-page">
      <PageHeader
        title="Artikel"
        description="Kabar dan tulisan yang tampil di profil publik."
      />
      <Suspense fallback={<ListSkeleton thumb />}>
        <EntityArticleContent params={props.params} />
      </Suspense>
    </div>
  );
}

async function EntityArticleContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/artikel">, "params">) {
  const { ulid } = await params;
  const [entity, articles] = await Promise.all([getEntity(ulid), listArticles(ulid)]);
  const offer = await getPlanOffer(ulid, {
    featureKey: "articles_max",
    requires: "articles",
    limit: entity.articles_limit,
    visible: articles.length >= entity.articles_limit,
  });

  return (
    <>
      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <ArticleManager
          ulid={entity.id}
          initialArticles={articles}
          initialLayout={entity.article_layout}
          canManage={entity.can_manage_articles}
          limit={entity.articles_limit}
          planName={entity.plan?.name}
          offer={offer}
          categorySlug={entity.category?.slug ?? null}
          entitySlug={entity.slug}
        />
      </div>
    </>
  );
}
