import type { Metadata } from "next";
import { Suspense } from "react";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { FormsManager } from "@/components/dashboard/forms-manager";
import { getEntity } from "@/lib/api/entities";
import { listForms } from "@/lib/api/forms";

export const metadata: Metadata = { title: "Formulir Entitas" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityFormsPage(props: PageProps<"/dashboard/entitas/[ulid]/formulir">) {
  return (
    <Suspense fallback={null}>
      <EntityFormsContent params={props.params} />
    </Suspense>
  );
}

async function EntityFormsContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/formulir">, "params">) {
  const { ulid } = await params;
  const [entity, forms] = await Promise.all([getEntity(ulid), listForms(ulid)]);

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="formulir" />
      </div>

      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <FormsManager entity={entity} forms={forms} />
      </div>
    </div>
  );
}
