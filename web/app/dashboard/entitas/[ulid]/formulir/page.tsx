import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { ContactFormCard } from "@/components/dashboard/contact-form-card";
import { FormsManager } from "@/components/dashboard/forms-manager";
import { getEntity } from "@/lib/api/entities";
import { listForms } from "@/lib/api/forms";
import { getPlanOffer } from "@/lib/api/plan-offer";
import { FormsSkeleton } from "@/components/dashboard/page-skeletons";

export const metadata: Metadata = { title: "Formulir Entitas" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityFormsPage(props: PageProps<"/dashboard/entitas/[ulid]/formulir">) {
  return (
    <div className="fc-page">
      <PageHeader
        title="Formulir"
        description="Formulir yang bisa diisi warga di profil publik, dan kiriman yang masuk."
      />
      <Suspense fallback={<FormsSkeleton />}>
        <EntityFormsContent params={props.params} />
      </Suspense>
    </div>
  );
}

async function EntityFormsContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/formulir">, "params">) {
  const { ulid } = await params;
  const [entity, forms] = await Promise.all([getEntity(ulid), listForms(ulid)]);
  // Dua fitur berbeda, jadi paket yang membukanya juga bisa berbeda.
  const [contactOffer, customOffer] = await Promise.all([
    getPlanOffer(ulid, { featureKey: "contact_form", limit: null, visible: !entity.has_contact_form }),
    getPlanOffer(ulid, {
      featureKey: "custom_forms",
      limit: entity.forms_limit,
      visible: entity.forms_used >= entity.forms_limit,
    }),
  ]);

  return (
    <>
      <div className="mt-7 flex flex-col gap-5">
        <ContactFormCard entity={entity} form={forms.find((form) => form.kind === "contact")} offer={contactOffer} />
        <section
          aria-labelledby="custom-forms-heading"
          className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5"
        >
          <FormsManager entity={entity} forms={forms.filter((form) => form.kind !== "contact")} offer={customOffer} />
        </section>
      </div>
    </>
  );
}
