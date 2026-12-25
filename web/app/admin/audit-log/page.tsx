import type { Metadata } from "next";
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
import { listAuditLogs } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import { auditActionLabel, auditSubjectLabel } from "@/lib/audit-labels";
import type { AdminCollection, AuditLogEntry } from "@/lib/api/admin-types";
import { formatTanggalWaktu } from "@/lib/utils";

/**
 * `instant = false`: halaman ini membaca data per-permintaan di balik
 * login (cookie sesi → `Authorization: Bearer`), jadi tidak ada yang bisa
 * di-prerender saat build. Next.js 16 `cacheComponents` menuntut akses
 * dinamis dibungkus `<Suspense>` ATAU route-nya dinyatakan blocking —
 * untuk dashboard admin yang kedua yang benar: shell kosong yang
 * di-prerender tidak berguna bagi halaman yang seluruh isinya tergantung
 * siapa yang login dan izin apa yang ia punya.
 *
 * Bedanya dengan halaman publik: di sana shell PPR memang berharga
 * (SEO + muat cepat bagi anonim), jadi `app/direktori` memakai
 * `<Suspense>`, bukan ini.
 */
export const instant = false;

export const metadata: Metadata = { title: "Audit log" };

async function loadAuditLogs(page: number): Promise<AdminCollection<AuditLogEntry> | "forbidden"> {
  try {
    return await listAuditLogs({ page });
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

/**
 * Audit log — wajib menampilkan aktor (CLAUDE.md "log tanpa aktor tidak
 * berguna saat insiden"). Baris dengan `actor: null` dirender eksplisit
 * sebagai "Tidak tercatat" (bukan disembunyikan atau dikosongkan) karena
 * itu TEMUAN yang perlu terlihat oleh admin yang membaca log, bukan
 * dirapikan oleh UI.
 *
 * Fetch dipisah dari JSX (`loadAuditLogs` di luar try/catch yang
 * merender) — eslint `react-hooks/error-boundaries` menolak JSX
 * dikonstruksi di dalam try/catch karena React tidak langsung me-render
 * komponen saat JSX dibuat, jadi error render tidak akan tertangkap di
 * sana.
 */
export default async function AdminAuditLogPage(
  props: PageProps<"/admin/audit-log">
) {
  const searchParams = await props.searchParams;
  const page = typeof searchParams.page === "string" ? Number(searchParams.page) : 1;

  const result = await loadAuditLogs(page);

  if (result === "forbidden") {
    return (
      <div className="fc-page">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          Audit log
        </h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak melihat audit log." />
        </div>
      </div>
    );
  }

  const missingActorCount = result.data.filter((entry) => entry.actor === null).length;

  return (
    <div className="fc-page">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        Audit log
      </h1>
      <p className="mt-2 text-fc-body text-fc-muted">
        Riwayat tindakan penting di platform: verifikasi, perubahan role,
        status entitas, dan izin.
      </p>

      {missingActorCount > 0 && (
        <p
          role="alert"
          className="mt-4 rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta"
        >
          {missingActorCount} baris di halaman ini tidak punya aktor tercatat.
        </p>
      )}

      {result.data.length === 0 ? (
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">Belum ada aktivitas tercatat.</p>
        </div>
      ) : (
        <div className="mt-8 flex flex-col gap-4">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Waktu</TableHead>
                <TableHead>Aktor</TableHead>
                <TableHead>Aksi</TableHead>
                <TableHead>Subjek</TableHead>
                <TableHead>Perubahan</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {result.data.map((entry, index) => (
                <TableRow key={`${entry.created_at}-${index}`}>
                  <TableCell className="whitespace-nowrap text-fc-body-sm text-fc-muted">
                    {formatTanggalWaktu(entry.created_at)}
                  </TableCell>
                  <TableCell>
                    {entry.actor ? (
                      <span className="text-fc-ink">{entry.actor}</span>
                    ) : (
                      <span className="font-medium text-fc-danger-cta">Tidak tercatat</span>
                    )}
                    {/* "Masuk sebagai": siapa yang sebenarnya menekan tombolnya. */}
                    {entry.impersonator && (
                      <span className="block text-fc-tag font-normal text-fc-muted">
                        oleh {entry.impersonator} lewat masuk sebagai
                      </span>
                    )}
                  </TableCell>
                  <TableCell>
                    <span className="block text-fc-body-sm text-fc-ink">
                      {auditActionLabel(entry.action) ?? entry.action}
                    </span>
                    {auditActionLabel(entry.action) && (
                      <span className="block text-fc-tag font-normal text-fc-muted">{entry.action}</span>
                    )}
                  </TableCell>
                  <TableCell className="text-fc-body-sm text-fc-muted">
                    {auditSubjectLabel(entry.subject_type)}
                  </TableCell>
                  <TableCell className="max-w-xs truncate text-fc-body-sm text-fc-muted">
                    {entry.changes ? JSON.stringify(entry.changes) : "-"}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>

          <Pagination
            currentPage={result.meta.current_page}
            lastPage={result.meta.last_page}
            buildHref={(targetPage) => `/admin/audit-log?page=${targetPage}`}
          />
        </div>
      )}
    </div>
  );
}
