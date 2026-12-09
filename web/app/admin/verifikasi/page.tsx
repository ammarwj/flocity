import type { Metadata } from "next";
import { Badge } from "@/components/ui/badge";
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
import { VerificationDecision } from "@/components/admin/verification-decision";
import { listAdminVerifications } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { AdminCollection, AdminVerification } from "@/lib/api/admin-types";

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

export const metadata: Metadata = { title: "Verifikasi" };

const STATUS_LABEL: Record<string, string> = {
  unverified: "Belum diajukan",
  pending: "Menunggu",
  verified: "Terverifikasi",
  rejected: "Ditolak",
  suspended: "Ditangguhkan",
};

async function loadVerifications(
  status: string | undefined,
  page: number
): Promise<AdminCollection<AdminVerification> | "forbidden"> {
  try {
    return await listAdminVerifications({ status, page });
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

/**
 * Antrean verifikasi entitas (PRD §8.4). `documents` TIDAK ditampilkan
 * sebagai tautan langsung di sini — nilainya `jsonb` bebas dari API dan
 * bentuknya belum dikontrak sebagai URL R2 siap pakai; merender apa
 * adanya berisiko menghasilkan tautan yang salah bentuk. Dicatat sebagai
 * gap di laporan tugas: officer hari ini memverifikasi dari jumlah
 * dokumen yang diajukan, bukan previewnya. Fetch dipisah dari JSX
 * (eslint `react-hooks/error-boundaries`).
 */
export default async function AdminVerificationsPage(
  props: PageProps<"/admin/verifikasi">
) {
  const searchParams = await props.searchParams;
  const page = typeof searchParams.page === "string" ? Number(searchParams.page) : 1;
  const status = typeof searchParams.status === "string" ? searchParams.status : undefined;

  const result = await loadVerifications(status, page);

  if (result === "forbidden") {
    return (
      <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          Verifikasi
        </h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak mengelola verifikasi." />
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        Verifikasi
      </h1>
      <p className="mt-2 text-fc-body text-fc-muted">
        Periksa dokumen pendukung dan putuskan status verifikasi entitas.
      </p>

      {result.data.length === 0 ? (
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">Tidak ada pengajuan verifikasi.</p>
        </div>
      ) : (
        <div className="mt-8 flex flex-col gap-4">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Entitas</TableHead>
                <TableHead>Dokumen</TableHead>
                <TableHead>Diperiksa oleh</TableHead>
                <TableHead>Status</TableHead>
                <TableHead className="text-right">Keputusan</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {result.data.map((verification) => (
                <TableRow key={verification.entity_id}>
                  <TableCell>
                    {/*
                      Bukan tautan ke profil publik: URL profil berbentuk
                      `/<kategori>/<slug>` (PRD §5.4), tapi
                      `AdminVerificationResource` tidak menerbitkan slug
                      kategori — merangkai URL dari slug entitas saja
                      akan 404. Dicatat sebagai gap di laporan tugas.
                    */}
                    <p className="font-medium text-fc-ink">{verification.entity_name}</p>
                    <p className="text-fc-body-sm text-fc-muted">/{verification.entity_slug}</p>
                  </TableCell>
                  <TableCell className="tabular-nums text-fc-body-sm text-fc-muted">
                    {Array.isArray(verification.documents) ? verification.documents.length : 0} berkas
                  </TableCell>
                  <TableCell className="text-fc-body-sm text-fc-muted">
                    {verification.reviewed_by ?? "—"}
                  </TableCell>
                  <TableCell>
                    <Badge variant={verification.status === "verified" ? "ok" : "outline"}>
                      {STATUS_LABEL[verification.status] ?? verification.status}
                    </Badge>
                  </TableCell>
                  <TableCell className="text-right">
                    <VerificationDecision
                      entityUlid={verification.entity_id}
                      status={verification.status}
                    />
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>

          <Pagination
            currentPage={result.meta.current_page}
            lastPage={result.meta.last_page}
            buildHref={(targetPage) =>
              `/admin/verifikasi?page=${targetPage}${status ? `&status=${status}` : ""}`
            }
          />
        </div>
      )}
    </div>
  );
}
