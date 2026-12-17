import type { Metadata } from "next";
import { Suspense } from "react";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { ArticleManager } from "@/components/dashboard/article-manager";
import { getEntity } from "@/lib/api/entities";
import { listArticles } from "@/lib/api/articles";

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
  const [entity, articles] = await Promise.all([getEntity(ulid), listArticles(ulid)]);

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="artikel" />
      </div>

      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <ArticleManager
          ulid={entity.id}
          initialArticles={articles}
          categorySlug={entity.category?.slug ?? null}
          entitySlug={entity.slug}
        />
      </div>
    </div>
  );
}
