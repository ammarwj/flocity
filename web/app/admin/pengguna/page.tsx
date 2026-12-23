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
import { UserStatusSelect } from "@/components/admin/user-status-select";
import { UserRoleSelect } from "@/components/admin/user-role-select";
import { PermissionManageDialog } from "@/components/admin/permission-manage-dialog";
import { UserCreateDialog } from "@/components/admin/user-create-dialog";
import { ImpersonateUserDialog } from "@/components/admin/impersonate-user-dialog";
import { PageHeader } from "@/components/shell/page-header";
import { listAdminUsers } from "@/lib/api/admin";
import { getCurrentUser } from "@/lib/api/auth";
import { ApiError } from "@/lib/api/client";
import type { AdminUserCollection } from "@/lib/api/admin-types";
import type { AuthUser } from "@/lib/api/types";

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

export const metadata: Metadata = { title: "Pengguna" };

async function loadUsers(
  status: string | undefined,
  page: number
): Promise<AdminUserCollection | "forbidden"> {
  try {
    return await listAdminUsers({ status, page });
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

/**
 * Daftar pengguna platform. `users.view` dibaca lewat 403 yang ditangkap
 * di `loadUsers` (gate reaktif) — tidak ada percabangan berdasarkan nama
 * role (CLAUDE.md "jangan pernah menulis if role.slug === 'admin'").
 * Fetch dipisah dari JSX (eslint `react-hooks/error-boundaries` menolak
 * JSX dikonstruksi di dalam try/catch).
 *
 * Kontrol yang pasti ditolak tidak dirender. Yang memutuskan adalah flag
 * dari API, bukan nama role yang ditebak di sini:
 * - `abilities.can_create_users` → tombol "Tambah pengguna"
 * - `abilities.can_manage_roles` → pemilih role (dan pilihan role saat menambah)
 * - `row.can_manage_permissions` → tombol "Atur izin" per baris
 *
 * Versi sebelumnya mencari baris viewer di halaman daftar yang sedang
 * tampil untuk menebak "apakah saya super admin"; di halaman 2 ke atas
 * barisnya tidak ada, jadi super admin kehilangan semua kontrolnya.
 */
export default async function AdminUsersPage(
  props: PageProps<"/admin/pengguna">
) {
  const searchParams = await props.searchParams;
  const page = typeof searchParams.page === "string" ? Number(searchParams.page) : 1;
  const status = typeof searchParams.status === "string" ? searchParams.status : undefined;

  const currentUser: AuthUser = await getCurrentUser();
  const result = await loadUsers(status, page);

  if (result === "forbidden") {
    return (
      <div className="fc-page">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          Pengguna
        </h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak melihat daftar pengguna." />
        </div>
      </div>
    );
  }

  const canManageRoles = result.abilities.can_manage_roles;
  // Kolom "Akses" mengikuti kemampuan PEMANGGIL (flag halaman dari API), bukan
  // ada-tidaknya baris yang bisa dimasuki: kolom yang muncul-hilang antar
  // halaman daftar membuat tabel melompat.
  const canImpersonate = result.abilities.can_impersonate;

  return (
    <div className="fc-page">
      <PageHeader
        title="Pengguna"
        description="Kelola akun, role platform, dan izin tiap admin."
        actions={
          result.abilities.can_create_users ? (
            <UserCreateDialog canAssignRole={result.abilities.can_manage_roles} />
          ) : undefined
        }
      />

      {result.data.length === 0 ? (
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">Tidak ada pengguna yang cocok.</p>
        </div>
      ) : (
        <div className="mt-8 flex flex-col gap-4">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Nama</TableHead>
                <TableHead>Status</TableHead>
                <TableHead>Role platform</TableHead>
                <TableHead>Izin</TableHead>
                {canImpersonate && <TableHead>Akses</TableHead>}
              </TableRow>
            </TableHeader>
            <TableBody>
              {result.data.map((row) => {
                const isSelf = row.id === currentUser.id;
                return (
                  <TableRow key={row.id}>
                    <TableCell>
                      <p className="font-medium text-fc-ink">{row.name}</p>
                      <p className="text-fc-body-sm text-fc-muted">{row.email}</p>
                    </TableCell>
                    <TableCell>
                      <UserStatusSelect ulid={row.id} status={row.status} isSelf={isSelf} />
                    </TableCell>
                    <TableCell>
                      {canManageRoles ? (
                        <UserRoleSelect
                          ulid={row.id}
                          platformRole={row.platform_role}
                          isSelf={isSelf}
                        />
                      ) : row.platform_role ? (
                        <Badge>
                          {row.platform_role === "super_admin" ? "Super admin" : "Admin"}
                        </Badge>
                      ) : (
                        <span className="text-fc-body-sm text-fc-muted">Bukan staf</span>
                      )}
                    </TableCell>
                    <TableCell>
                      {row.can_manage_permissions ? (
                        <PermissionManageDialog ulid={row.id} userName={row.name} />
                      ) : row.platform_role === "super_admin" ? (
                        <span className="text-fc-body-sm text-fc-muted">Akses penuh</span>
                      ) : row.is_platform_staff ? (
                        <span className="text-fc-body-sm text-fc-muted">Diatur Super Admin</span>
                      ) : (
                        <span className="text-fc-body-sm text-fc-muted">-</span>
                      )}
                    </TableCell>
                    {canImpersonate && (
                      <TableCell>
                        {row.can_impersonate ? (
                          <ImpersonateUserDialog ulid={row.id} name={row.name} email={row.email} />
                        ) : (
                          <span className="text-fc-body-sm text-fc-muted">
                            {isSelf ? "Akun Anda" : row.is_platform_staff ? "Staf platform" : "Akun tidak aktif"}
                          </span>
                        )}
                      </TableCell>
                    )}
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>

          <Pagination
            currentPage={result.meta.current_page}
            lastPage={result.meta.last_page}
            buildHref={(targetPage) =>
              `/admin/pengguna?page=${targetPage}${status ? `&status=${status}` : ""}`
            }
          />
        </div>
      )}

      <p className="mt-6 text-fc-body-sm text-fc-muted">
        Total <span className="tabular-nums">{result.meta.total}</span> pengguna
      </p>
    </div>
  );
}
