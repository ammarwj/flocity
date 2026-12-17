import type { Metadata } from "next";
import { Suspense } from "react";
import Link from "next/link";
import { notFound } from "next/navigation";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { DeleteSubmissionButton } from "@/components/dashboard/delete-submission-button";
import { getEntity } from "@/lib/api/entities";
import { getFormSubmission } from "@/lib/api/forms";
import { ApiError } from "@/lib/api/client";
import { formatTanggalWaktu } from "@/lib/utils";

export const metadata: Metadata = { title: "Isi Kiriman", robots: { index: false } };

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function SubmissionDetailPage(
  props: PageProps<"/dashboard/entitas/[ulid]/formulir/[formUlid]/kiriman/[submissionUlid]">
) {
  return (
    <Suspense fallback={null}>
      <SubmissionDetailContent params={props.params} />
    </Suspense>
  );
}

async function SubmissionDetailContent({
  params,
}: Pick<
  PageProps<"/dashboard/entitas/[ulid]/formulir/[formUlid]/kiriman/[submissionUlid]">,
  "params"
>) {
  const { ulid, formUlid, submissionUlid } = await params;
  const entity = await getEntity(ulid);

  let submission;
  try {
    submission = await getFormSubmission(submissionUlid);
  } catch (error) {
    if (error instanceof ApiError && (error.status === 404 || error.status === 403)) {
      // 403 dan 404 sengaja tampil sama: tidak membedakan "tidak ada" dari
      // "bukan milik Anda".
      notFound();
    }
    throw error;
  }

  // Kiriman harus milik formulir di URL — URL yang dibelokkan tidak boleh
  // menampilkan kiriman formulir lain seolah ia bagian dari yang ini.
  if (submission.form.id !== formUlid) notFound();

  const backHref = `/dashboard/entitas/${entity.id}/formulir/${formUlid}/kiriman`;

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="formulir" />
      </div>

      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <Link
          href={backHref}
          className="inline-flex min-h-11 items-center text-fc-body-sm font-medium text-fc-primary hover:underline"
        >
          Kembali ke daftar kiriman
        </Link>
        <p className="text-fc-lead font-semibold text-fc-ink">{submission.form.name}</p>
        <p className="mt-1 text-fc-body-sm text-fc-muted">
          Dikirim {formatTanggalWaktu(submission.submitted_at)}
        </p>

        <dl className="mt-6 flex max-w-[720px] flex-col gap-5">
          {submission.answers.map((answer, index) => (
            <div key={index} className="border-b border-fc-line pb-4 last:border-b-0">
              <dt className="text-fc-body-sm font-medium text-fc-muted">
                {answer.label ?? "Isian"}
              </dt>
              <dd className="mt-1 whitespace-pre-wrap break-words text-fc-body text-fc-ink">
                {Array.isArray(answer.value) ? answer.value.join(", ") : (answer.value ?? "—")}
              </dd>
            </div>
          ))}
        </dl>

        {submission.can_delete && (
          <div className="mt-8">
            <DeleteSubmissionButton submissionUlid={submission.id} backHref={backHref} />
          </div>
        )}
      </div>
    </div>
  );
}
