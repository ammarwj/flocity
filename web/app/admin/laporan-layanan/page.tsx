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

/**
 * Halaman di balik login, seluruh isinya memuat data pribadi pelapor —
 * tidak ada shell statis yang berguna di sini (pola sama dengan
 * `/admin/layanan`, CLAUDE.md).
 */
export const instant = false;

export const metadata: Metadata = { title: "Laporan Layanan Publik" };

function statusBadge(status: PublicServiceReportStatus) {
  if (status === "resolved") return <Badge variant="ok">Selesai</Badge>;
  if (status === "rejected") return <Badge variant="outline">Ditolak</Badge>;
  return <Badge variant="default">Menunggu</Badge>;
}

function formatDate(value: string): string {
  return new Date(value).toLocaleDateString("id-ID", {
    day: "numeric",
    month: "short",
    year: "numeric",
  });
}

async function loadReports(
  status: string | undefined,
  page: number
): Promise<AdminCollection<AdminPublicServiceReport> | "forbidden"> {
  try {
    return await listAdminPublicServiceReports({
      status: status === "pending" || status === "resolved" || status === "rejected" ? status : undefined,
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
  const status = typeof searchParams.status === "string" ? searchParams.status : "pending";

  const result = await loadReports(status, page);

  if (result === "forbidden") {
    return (
      <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          Laporan Layanan Publik
        </h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak melihat laporan layanan publik." />
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <div>
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          Laporan Layanan Publik
        </h1>
        <p className="mt-2 text-fc-body text-fc-muted">
          Laporan warga atas data yang salah. Menindak laporan TIDAK mengubah data layanan —
          perbaikan datanya sendiri dilakukan di halaman layanan.
        </p>
      </div>

      <div className="mt-6">
        <PublicServiceReportFilters />
      </div>

      {result.data.length === 0 ? (
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">
            {status
              ? "Tidak ada laporan dengan status ini."
              : "Belum ada laporan masuk."}
          </p>
        </div>
      ) : (
        <div className="mt-8 flex flex-col gap-4">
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
                    <p className="font-medium text-fc-ink">{report.public_service?.name ?? "—"}</p>
                    {report.public_service && (
                      <p className="text-fc-body-sm text-fc-muted">/{report.public_service.slug}</p>
                    )}
                  </TableCell>
                  <TableCell className="text-fc-body-sm text-fc-ink-soft">
                    {issueTypeLabel(report.issue_type)}
                  </TableCell>
                  <TableCell>{statusBadge(report.status)}</TableCell>
                  <TableCell className="text-fc-body-sm text-fc-muted">
                    {formatDate(report.created_at)}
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
              if (status) params.set("status", status);
              return `/admin/laporan-layanan?${params}`;
            }}
          />
        </div>
      )}

      <p className="mt-6 text-fc-body-sm text-fc-muted">
        Total <span className="tabular-nums">{result.meta.total}</span> laporan.
      </p>
    </div>
  );
}
