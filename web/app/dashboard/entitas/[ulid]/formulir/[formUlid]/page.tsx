import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import Link from "next/link";
import { notFound } from "next/navigation";
import { FormDesigner } from "@/components/dashboard/form-designer";
import { Button } from "@/components/ui/button";
import { getEntity } from "@/lib/api/entities";
import { getForm } from "@/lib/api/forms";
import { getPlanOffer } from "@/lib/api/plan-offer";
import { ListSkeleton } from "@/components/dashboard/page-skeletons";

export const metadata: Metadata = { title: "Atur formulir" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityFormDesignerPage(
  props: PageProps<"/dashboard/entitas/[ulid]/formulir/[formUlid]">
) {
  return (
    <div className="fc-page">
      <PageHeader
        title="Formulir"
        description="Formulir yang bisa diisi warga di profil publik, dan kiriman yang masuk."
      />
      <Suspense fallback={<ListSkeleton />}>
        <EntityFormDesignerContent params={props.params} />
      </Suspense>
    </div>
  );
}

async function EntityFormDesignerContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/formulir/[formUlid]">, "params">) {
  const { ulid, formUlid } = await params;
  const [entity, form] = await Promise.all([getEntity(ulid), getForm(ulid, formUlid)]);

  if (!form) notFound();

  const offer = await getPlanOffer(ulid, {
    featureKey: "form_fields_max",
    requires: "custom_forms",
    limit: entity.form_fields_limit,
    // Isian ditambah di klien, jadi jatahnya bisa habis tanpa memuat ulang halaman.
    visible: form.can_edit,
  });

  return (
    <>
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

        <FormDesigner entity={entity} form={form} offer={offer} />
      </div>
    </>
  );
}
