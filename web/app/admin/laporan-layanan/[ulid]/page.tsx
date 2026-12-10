import type { Metadata } from "next";
import { notFound } from "next/navigation";
import Link from "next/link";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { AccessDenied } from "@/components/admin/access-denied";
import { PublicServiceReportHandleActions } from "@/components/admin/public-service-report-handle-actions";
import { getAdminPublicServiceReport } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { AdminPublicServiceReport } from "@/lib/api/admin-types";
import { issueTypeLabel } from "@/lib/public-service-report-format";

export const instant = false;

export const metadata: Metadata = { title: "Laporan Layanan Publik" };

type LoadResult =
  | { kind: "ok"; report: AdminPublicServiceReport }
  | { kind: "forbidden" }
  | { kind: "not_found" };

async function loadReport(ulid: string): Promise<LoadResult> {
  try {
    const report = await getAdminPublicServiceReport(ulid);
    return { kind: "ok", report };
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return { kind: "forbidden" };
    if (error instanceof ApiError && error.status === 404) return { kind: "not_found" };
    throw error;
  }
}

function formatDateTime(value: string | null): string {
  if (!value) return "Belum pernah";
  return new Date(value).toLocaleString("id-ID", {
    day: "numeric",
    month: "long",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

/**
 * Detail + tindak satu laporan (docs/phase3-progress.md Tahap 6).
 * Data pelapor (`reporter_name`/`reporter_contact`) HANYA tampil di
 * sini — UU PDP, CLAUDE.md "data formulir hanya untuk pengelola
 * berizin di entitas itu" (prinsip yang sama berlaku walau laporan ini
 * bukan milik entitas). Tidak pernah di judul tab atau notifikasi.
 */
export default async function AdminPublicServiceReportPage(
  props: PageProps<"/admin/laporan-layanan/[ulid]">
) {
  const { ulid } = await props.params;
  const result = await loadReport(ulid);

  if (result.kind === "not_found") notFound();

  if (result.kind === "forbidden") {
    return (
      <div className="mx-auto max-w-[900px] px-16 py-10 max-[900px]:px-6">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          Laporan Layanan Publik
        </h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak melihat laporan layanan publik." />
        </div>
      </div>
    );
  }

  const { report } = result;
  const hasIdentity = Boolean(report.reporter_name || report.reporter_contact);

  return (
    <div className="mx-auto max-w-[900px] px-16 py-10 max-[900px]:px-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
            Laporan — {issueTypeLabel(report.issue_type)}
          </h1>
          <p className="mt-2 text-fc-body text-fc-muted">
            Dilaporkan {formatDateTime(report.created_at)}
          </p>
        </div>
        {report.public_service && (
          <Button
            variant="outline"
            render={<Link href={`/admin/layanan/${report.public_service.ulid}`} />}
          >
            Buka halaman layanan
          </Button>
        )}
      </div>

      <div className="mt-8 flex flex-col gap-5">
        <section className="rounded-card border border-fc-line bg-fc-surface p-6 shadow-fc-card">
          <h2 className="text-fc-h3 font-semibold text-fc-ink">Layanan terkait</h2>
          <p className="mt-2 text-fc-body text-fc-ink-soft">
            {report.public_service?.name ?? "Layanan ini sudah tidak ada."}
          </p>
          {report.public_service && (
            <p className="text-fc-body-sm text-fc-muted">/{report.public_service.slug}</p>
          )}
        </section>

        <section className="rounded-card border border-fc-line bg-fc-surface p-6 shadow-fc-card">
          <h2 className="text-fc-h3 font-semibold text-fc-ink">Keterangan dari pelapor</h2>
          <p className="mt-2 whitespace-pre-wrap text-fc-body text-fc-ink-soft">{report.message}</p>
        </section>

        {/*
          Data pribadi — ditandai sebagai bagian terpisah dari isi
          laporan, bukan dicampur jadi satu daftar, supaya terlihat
          jelas kapan halaman ini menampilkan identitas orang.
        */}
        <section className="rounded-card border border-fc-line bg-fc-surface p-6 shadow-fc-card">
          <h2 className="text-fc-h3 font-semibold text-fc-ink">Data pelapor</h2>
          {hasIdentity ? (
            <dl className="mt-2 flex flex-col gap-1.5 text-fc-body text-fc-ink-soft">
              {report.reporter_name && (
                <div className="flex gap-2">
                  <dt className="font-medium text-fc-ink">Nama:</dt>
                  <dd>{report.reporter_name}</dd>
                </div>
              )}
              {report.reporter_contact && (
                <div className="flex gap-2">
                  <dt className="font-medium text-fc-ink">Kontak:</dt>
                  <dd>{report.reporter_contact}</dd>
                </div>
              )}
            </dl>
          ) : (
            <p className="mt-2 text-fc-body text-fc-muted">
              Pelapor tidak menyertakan identitas apa pun — laporan ini anonim.
            </p>
          )}
        </section>

        <section className="rounded-card border border-fc-line bg-fc-surface p-6 shadow-fc-card">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 className="text-fc-h3 font-semibold text-fc-ink">Status</h2>
            <Badge variant={report.status === "resolved" ? "ok" : report.status === "rejected" ? "outline" : "default"}>
              {report.status === "resolved" ? "Selesai" : report.status === "rejected" ? "Ditolak" : "Menunggu"}
            </Badge>
          </div>
          {report.status !== "pending" && (
            <dl className="mt-3 flex flex-col gap-1.5 text-fc-body text-fc-ink-soft">
              <div className="flex gap-2">
                <dt className="font-medium text-fc-ink">Ditindak oleh:</dt>
                <dd>{report.handled_by ?? "—"}</dd>
              </div>
              <div className="flex gap-2">
                <dt className="font-medium text-fc-ink">Pada:</dt>
                <dd>{formatDateTime(report.handled_at)}</dd>
              </div>
              {report.admin_note && (
                <div className="flex gap-2">
                  <dt className="font-medium text-fc-ink">Catatan:</dt>
                  <dd className="whitespace-pre-wrap">{report.admin_note}</dd>
                </div>
              )}
            </dl>
          )}
        </section>

        <PublicServiceReportHandleActions ulid={report.ulid} status={report.status} />
      </div>
    </div>
  );
}
