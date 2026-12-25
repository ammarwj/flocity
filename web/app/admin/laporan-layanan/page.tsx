import type { Metadata } from "next";
import Link from "next/link";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { Pagination } from "@/components/ui/pagination";
import { AccessDenied } from "@/components/admin/access-denied";
import { PublicServiceReportFilters } from "@/components/admin/public-service-report-filters";
import { listAdminPublicServiceReports } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { AdminCollection, AdminPublicServiceReport, PublicServiceReportStatus } from "@/lib/api/admin-types";
import { issueTypeLabel } from "@/lib/public-service-report-format";
import { formatTanggalRingkas } from "@/lib/utils";
import { PageHeader } from "@/components/shell/page-header";

/**
 * Halaman di balik login, seluruh isinya memuat data pribadi pelapor —
 * tidak ada shell statis yang berguna di sini (pola sama dengan
 * `/admin/layanan`, CLAUDE.md).
 */
export const instant = false;

export const metadata: Metadata = { title: "Laporan warga" };

function statusBadge(status: PublicServiceReportStatus) {
  if (status === "resolved") return <Badge variant="ok">Selesai</Badge>;
  if (status === "rejected") return <Badge variant="outline">Ditolak</Badge>;
  return <Badge variant="default">Menunggu</Badge>;
}

/** `all` hanya ada di URL web; API menerimanya sebagai "tanpa filter status". */
const REPORT_STATUSES = ["pending", "resolved", "rejected", "all"] as const;

async function loadReports(
  status: (typeof REPORT_STATUSES)[number],
  page: number
): Promise<AdminCollection<AdminPublicServiceReport> | "forbidden"> {
  try {
    return await listAdminPublicServiceReports({
      status: status === "all" ? undefined : status,
      page,
    });
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

/**
 * Antrean moderasi laporan warga (docs/phase3-progress.md Tahap 6).
 * Menampilkan `reporter_name` di kolom TIDAK dilakukan di sini — data
 * pribadi pelapor (UU PDP) hanya tampil di halaman detail
 * (`/admin/laporan-layanan/[ulid]`), bukan di daftar yang lebih sering
 * dibuka sambil lalu.
 */
export default async function AdminPublicServiceReportsPage(
  props: PageProps<"/admin/laporan-layanan">
) {
  const searchParams = await props.searchParams;
  const page = typeof searchParams.page === "string" ? Number(searchParams.page) : 1;
  const status = REPORT_STATUSES.find((item) => item === searchParams.status) ?? "pending";

  const result = await loadReports(status, page);

  if (result === "forbidden") {
    return (
      <div className="fc-page">
        <PageHeader title="Laporan warga" />
        <div className="mt-7">
          <AccessDenied message="Anda tidak berhak melihat laporan layanan publik." />
        </div>
      </div>
    );
  }

  return (
    <div className="fc-page">
      <PageHeader
        title="Laporan warga"
        description="Laporan warga atas data yang salah. Menindak laporan tidak mengubah data layanan. Perbaikan datanya sendiri dilakukan di halaman layanan."
      />

      <div className="mt-7">
        <PublicServiceReportFilters status={status} />
      </div>

      {result.data.length === 0 ? (
        <div className="mt-5 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">
            {status !== "all"
              ? "Tidak ada laporan dengan status ini."
              : "Belum ada laporan masuk."}
          </p>
        </div>
      ) : (
        <div className="mt-5 flex flex-col gap-4">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Layanan</TableHead>
                <TableHead>Jenis masalah</TableHead>
                <TableHead>Status</TableHead>
                <TableHead>Dilaporkan</TableHead>
                <TableHead className="text-right">Aksi</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {result.data.map((report) => (
                <TableRow key={report.ulid}>
                  <TableCell>
                    <p className="font-medium text-fc-ink">{report.public_service?.name ?? "-"}</p>
                    {report.public_service && (
                      <p className="text-fc-body-sm text-fc-muted">/{report.public_service.slug}</p>
                    )}
                  </TableCell>
                  <TableCell className="text-fc-body-sm text-fc-ink-soft">
                    {issueTypeLabel(report.issue_type)}
                  </TableCell>
                  <TableCell>{statusBadge(report.status)}</TableCell>
                  <TableCell className="text-fc-body-sm text-fc-muted">
                    {formatTanggalRingkas(report.created_at)}
                  </TableCell>
                  <TableCell className="text-right">
                    <Button
                      variant="outline"
                      size="sm"
                      className="min-h-11"
                      render={<Link href={`/admin/laporan-layanan/${report.ulid}`} />}
                    >
                      Tindak
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>

          <Pagination
            currentPage={result.meta.current_page}
            lastPage={result.meta.last_page}
            buildHref={(targetPage) => {
              const params = new URLSearchParams();
              params.set("page", String(targetPage));
              if (status !== "pending") params.set("status", status);
              return `/admin/laporan-layanan?${params}`;
            }}
          />
        </div>
      )}

      <p className="mt-6 text-fc-body-sm text-fc-muted">
        Total <span className="tabular-nums">{result.meta.total}</span> laporan
      </p>
    </div>
  );
}
