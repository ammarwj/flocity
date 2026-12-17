import type { Metadata } from "next";
import { Suspense } from "react";
import Link from "next/link";
import { notFound } from "next/navigation";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { FormDesigner } from "@/components/dashboard/form-designer";
import { Button } from "@/components/ui/button";
import { getEntity } from "@/lib/api/entities";
import { getForm } from "@/lib/api/forms";

export const metadata: Metadata = { title: "Atur Formulir" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityFormDesignerPage(
  props: PageProps<"/dashboard/entitas/[ulid]/formulir/[formUlid]">
) {
  return (
    <Suspense fallback={null}>
      <EntityFormDesignerContent params={props.params} />
    </Suspense>
  );
}

async function EntityFormDesignerContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/formulir/[formUlid]">, "params">) {
  const { ulid, formUlid } = await params;
  const [entity, form] = await Promise.all([getEntity(ulid), getForm(ulid, formUlid)]);

  if (!form) notFound();

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="formulir" />
      </div>

      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <div className="mb-8 flex flex-wrap items-center justify-between gap-3">
          <div>
            <Link
              href={`/dashboard/entitas/${entity.id}/formulir`}
              className="inline-flex min-h-11 items-center text-fc-body-sm font-medium text-fc-primary hover:underline"
            >
              Semua formulir
            </Link>
            <p className="text-fc-lead font-semibold text-fc-ink">{form.name}</p>
          </div>
          {form.can_view_submissions && (
            <Button
              variant="outline"
              render={<Link href={`/dashboard/entitas/${entity.id}/formulir/${form.id}/kiriman`} />}
            >
              Lihat kiriman
              {form.submissions_count !== null && (
                <span className="tabular-nums"> ({form.submissions_count})</span>
              )}
            </Button>
          )}
        </div>

        <FormDesigner entity={entity} form={form} />
      </div>
    </div>
  );
}
