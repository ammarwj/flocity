import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { EditLinksForm } from "@/components/dashboard/edit-links-form";
import { getEntity, getEntityLinks } from "@/lib/api/entities";

export const metadata: Metadata = { title: "Kontak Entitas" };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityLinksPage(
  props: PageProps<"/dashboard/entitas/[ulid]/kontak">
) {
  return (
    <Suspense fallback={null}>
      <EntityLinksContent params={props.params} />
    </Suspense>
  );
}

async function EntityLinksContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/kontak">, "params">) {
  const { ulid } = await params;
  const [entity, links] = await Promise.all([getEntity(ulid), getEntityLinks(ulid)]);

  return (
    <div className="fc-page">
      <PageHeader
        title="Kontak"
        description="Telepon, WhatsApp, email, dan tautan yang tampil di profil publik."
      />
      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        {entity.can_edit ? (
          <EditLinksForm ulid={entity.id} links={links} />
        ) : (
          <p className="text-fc-body text-fc-muted">
            Anda tidak memiliki izin untuk mengubah kontak entitas ini.
          </p>
        )}
      </div>
    </div>
  );
}
