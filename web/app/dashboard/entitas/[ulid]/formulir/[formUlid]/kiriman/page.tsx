import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import Link from "next/link";
import { notFound } from "next/navigation";
import { SubmissionsManager } from "@/components/dashboard/submissions-manager";
import { SubmissionExport } from "@/components/dashboard/submission-export";
import { Pagination } from "@/components/ui/pagination";
import { getEntity } from "@/lib/api/entities";
import { getForm, listFormSubmissions } from "@/lib/api/forms";
import { formatTanggalWaktu } from "@/lib/utils";
import { ListSkeleton } from "@/components/dashboard/page-skeletons";

export const metadata: Metadata = { title: "Kiriman Formulir", robots: { index: false } };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function FormSubmissionsPage(
  props: PageProps<"/dashboard/entitas/[ulid]/formulir/[formUlid]/kiriman">
) {
  return (
    <div className="fc-page">
      <PageHeader
        title="Formulir"
        description="Formulir yang bisa diisi warga di profil publik, dan kiriman yang masuk."
      />
      <Suspense fallback={<ListSkeleton />}>
        <FormSubmissionsContent params={props.params} searchParams={props.searchParams} />
      </Suspense>
    </div>
  );
}

async function FormSubmissionsContent({
  params,
  searchParams,
}: Pick<
  PageProps<"/dashboard/entitas/[ulid]/formulir/[formUlid]/kiriman">,
  "params" | "searchParams"
>) {
  const { ulid, formUlid } = await params;
  const { page: pageParam } = await searchParams;
  const page = Math.max(1, Number(Array.isArray(pageParam) ? pageParam[0] : pageParam) || 1);

  const [entity, form] = await Promise.all([getEntity(ulid), getForm(ulid, formUlid)]);
  if (!form) notFound();

  // Gerbang proaktif: tanpa izin baca kiriman, API TIDAK dipanggil sama
  // sekali dan tidak ada data yang dirender — bukan data lalu disembunyikan.
  const submissions =
    form.can_view_submissions && entity.can_view_form_submissions
      ? await listFormSubmissions(ulid, formUlid, page)
      : null;

  return (
    <>
      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <Link
          href={`/dashboard/entitas/${entity.id}/formulir${form.kind === "contact" ? "" : `/${form.id}`}`}
          className="inline-flex min-h-11 items-center text-fc-body-sm font-medium text-fc-primary hover:underline"
        >
          {form.kind === "contact" ? "Semua formulir" : `Kembali ke ${form.name}`}
        </Link>
        <p className="text-fc-lead font-semibold text-fc-ink">{form.kind === "contact" ? "Pesan dari formulir kontak" : `Kiriman: ${form.name}`}</p>

        {!submissions ? (
          <p className="mt-4 max-w-[640px] text-fc-body text-fc-muted">
            Anda tidak berhak membaca kiriman formulir ini. Isinya data pribadi warga; minta
            pemilik entitas memberi izin membaca kiriman.
          </p>
        ) : submissions.data.length === 0 ? (
          <p className="mt-4 text-fc-body text-fc-muted">
            Belum ada kiriman. Kiriman dari pengunjung akan muncul di sini, yang terbaru di atas.
          </p>
        ) : (
          <div className="mt-4 flex flex-col gap-4">
            <p className="text-fc-body-sm text-fc-muted">
              <span className="tabular-nums">{submissions.meta.total}</span> kiriman, yang terbaru
              di atas. Isi kiriman dibuka satu per satu.
            </p>
            {/* Owner saja (hak kepemilikan). Operator berizin baca tidak
                melihat panel ini sama sekali, bukan tombol yang dikelabukan. */}
            {form.can_export_submissions && (
              <SubmissionExport entityUlid={entity.id} formUlid={form.id} />
            )}
            <SubmissionsManager
              entityUlid={entity.id}
              formUlid={form.id}
              rows={submissions.data.map((row) => ({
                id: row.id,
                submittedLabel: formatTanggalWaktu(row.submitted_at),
              }))}
              canDelete={form.can_delete_submissions && entity.can_delete_form_submissions}
            />
            <Pagination
              currentPage={submissions.meta.current_page}
              lastPage={submissions.meta.last_page}
              buildHref={(p) =>
                `/dashboard/entitas/${entity.id}/formulir/${form.id}/kiriman?page=${p}`
              }
            />
          </div>
        )}
      </div>
    </>
  );
}
