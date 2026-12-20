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
import { EntityStatusSelect } from "@/components/admin/entity-status-select";
import { listAdminEntities } from "@/lib/api/admin";
import { getCategories } from "@/lib/api/categories";
import { ApiError } from "@/lib/api/client";
import type { AdminCollection, AdminEntity } from "@/lib/api/admin-types";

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

export const metadata: Metadata = { title: "Entitas" };

async function loadEntities(
  status: string | undefined,
  page: number
): Promise<AdminCollection<AdminEntity> | "forbidden"> {
  try {
    return await listAdminEntities({ status, page });
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

/**
 * Daftar entitas platform. `verification_status` di sini MURNI
 * informasi (dari relasi `entityVerification`, tidak pernah ditulis
 * lewat endpoint ini — CLAUDE.md "Verified tidak pernah diturunkan dari
 * paket"); mengubah status entitas di kolom sebelahnya tidak pernah
 * mengubah kolom ini. Fetch dipisah dari JSX (eslint
 * `react-hooks/error-boundaries`).
 */
export default async function AdminEntitiesPage(
  props: PageProps<"/admin/entitas">
) {
  const searchParams = await props.searchParams;
  const page = typeof searchParams.page === "string" ? Number(searchParams.page) : 1;
  const status = typeof searchParams.status === "string" ? searchParams.status : undefined;

  const [result, categories] = await Promise.all([loadEntities(status, page), getCategories()]);
  // API admin hanya mengirim slug kategori; nama dipetakan di sini dari daftar
  // kategori publik (cache), bukan dengan mengubah bentuk response API.
  const categoryName = new Map(categories.map((item) => [item.slug, item.name]));

  if (result === "forbidden") {
    return (
      <div className="fc-page">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          Entitas
        </h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak melihat daftar entitas." />
        </div>
      </div>
    );
  }

  return (
    <div className="fc-page">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        Entitas
      </h1>
      <p className="mt-2 text-fc-body text-fc-muted">
        Kelola status publikasi seluruh entitas terdaftar.
      </p>

      {result.data.length === 0 ? (
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">Tidak ada entitas yang cocok.</p>
        </div>
      ) : (
        <div className="mt-8 flex flex-col gap-4">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Nama</TableHead>
                <TableHead>Kategori</TableHead>
                <TableHead>Verifikasi</TableHead>
                <TableHead>Status</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {result.data.map((entity) => (
                <TableRow key={entity.id}>
                  <TableCell>
                    <p className="font-medium text-fc-ink">{entity.name}</p>
                    <p className="text-fc-body-sm text-fc-muted">/{entity.slug}</p>
                  </TableCell>
                  <TableCell className="text-fc-body-sm text-fc-muted">
                    {entity.primary_category
                      ? (categoryName.get(entity.primary_category) ?? entity.primary_category)
                      : "-"}
                  </TableCell>
                  <TableCell>
                    {entity.verification_status === "verified" ? (
                      <Badge variant="ok">Terverifikasi</Badge>
                    ) : (
                      <Badge variant="outline">
                        {entity.verification_status === "unverified"
                          ? "Belum diajukan"
                          : entity.verification_status === "pending"
                            ? "Menunggu"
                            : entity.verification_status === "rejected"
                              ? "Ditolak"
                              : (entity.verification_status ?? "Belum diajukan")}
                      </Badge>
                    )}
                  </TableCell>
                  <TableCell>
                    <EntityStatusSelect ulid={entity.id} status={entity.status} />
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>

          <Pagination
            currentPage={result.meta.current_page}
            lastPage={result.meta.last_page}
            buildHref={(targetPage) =>
              `/admin/entitas?page=${targetPage}${status ? `&status=${status}` : ""}`
            }
          />
        </div>
      )}

      <p className="mt-6 text-fc-body-sm text-fc-muted">
        Total <span className="tabular-nums">{result.meta.total}</span> entitas
      </p>
    </div>
  );
}
