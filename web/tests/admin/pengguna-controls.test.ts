import { beforeEach, describe, expect, test, vi } from "vitest";
import { UserCreateDialog } from "@/components/admin/user-create-dialog";
import { UserRoleSelect } from "@/components/admin/user-role-select";
import { PermissionManageDialog } from "@/components/admin/permission-manage-dialog";
import { ImpersonateUserDialog } from "@/components/admin/impersonate-user-dialog";
import type { AdminUser, AdminUserCollection } from "@/lib/api/admin-types";

/**
 * Kontrol di /admin/pengguna dirender dari flag API, bukan dari nama role
 * yang ditebak halaman.
 *
 * Pembanding utama: viewer super admin yang barisnya TIDAK ada di halaman
 * yang sedang tampil (halaman 2 ke atas). Cara lama, mencari baris viewer
 * di daftar, membuat super admin kehilangan semua kontrolnya di sana. Di
 * sini halaman sengaja tidak memuat baris viewer: kontrol tetap harus ada
 * karena `abilities` bilang boleh, dan harus hilang kalau `abilities`
 * bilang tidak, dengan data baris yang identik.
 */

vi.mock("@/lib/api/admin", () => ({ listAdminUsers: vi.fn() }));
vi.mock("@/lib/api/auth", () => ({ getCurrentUser: vi.fn() }));

type El = { type: unknown; props: Record<string, unknown> };

function isElement(node: unknown): node is El {
  return typeof node === "object" && node !== null && "type" in node && "props" in node;
}

/** Menelusuri SEMUA prop (termasuk `actions` di PageHeader), bukan hanya children. */
function findByType(node: unknown, type: unknown, found: El[] = []): El[] {
  if (Array.isArray(node)) {
    for (const child of node) findByType(child, type, found);
    return found;
  }
  if (!isElement(node)) return found;
  if (node.type === type) found.push(node);
  for (const value of Object.values(node.props)) findByType(value, type, found);
  return found;
}

function row(overrides: Partial<AdminUser>): AdminUser {
  return {
    id: "x",
    name: "Nama",
    email: "x@contoh.id",
    status: "active",
    platform_role: null,
    is_platform_staff: false,
    can_manage_permissions: false,
    can_impersonate: false,
    created_at: "2026-12-23T00:00:00Z",
    ...overrides,
  };
}

const rows: AdminUser[] = [
  row({ id: "adm-1", name: "Admin Satu", platform_role: "admin", is_platform_staff: true, can_manage_permissions: true }),
  row({ id: "adm-2", name: "Admin Dua", platform_role: "admin", is_platform_staff: true, can_manage_permissions: false }),
  row({ id: "warga-1", name: "Warga", can_impersonate: true }),
];

async function renderPage(abilities: AdminUserCollection["abilities"]) {
  const { listAdminUsers } = await import("@/lib/api/admin");
  const { getCurrentUser } = await import("@/lib/api/auth");
  // Viewer TIDAK ada di `rows`: kondisi halaman 2 yang dulu merusak gate.
  vi.mocked(getCurrentUser).mockResolvedValue({ id: "super-1", name: "Super", email: "s@contoh.id" } as never);
  vi.mocked(listAdminUsers).mockResolvedValue({
    data: rows,
    meta: { current_page: 2, last_page: 2, total: 23 },
    abilities,
  } as never);

  const { default: AdminUsersPage } = await import("@/app/admin/pengguna/page");
  return AdminUsersPage({ searchParams: Promise.resolve({ page: "2" }) } as never);
}

describe("/admin/pengguna: kontrol dari flag API", () => {
  beforeEach(() => vi.clearAllMocks());

  test("abilities penuh, viewer tidak ada di halaman: tombol tambah dan pemilih role tetap ada", async () => {
    const element = await renderPage({ can_create_users: true, can_manage_roles: true, can_impersonate: false });

    const create = findByType(element, UserCreateDialog);
    expect(create).toHaveLength(1);
    expect(create[0].props.canAssignRole).toBe(true);
    expect(findByType(element, UserRoleSelect)).toHaveLength(rows.length);
  });

  test("abilities kosong, data baris identik: tombol tambah dan pemilih role tidak dirender", async () => {
    const element = await renderPage({ can_create_users: false, can_manage_roles: false, can_impersonate: false });

    expect(findByType(element, UserCreateDialog)).toHaveLength(0);
    expect(findByType(element, UserRoleSelect)).toHaveLength(0);
  });

  test("boleh menambah tetapi tidak boleh memberi role: dialog tanpa pilihan role", async () => {
    const element = await renderPage({ can_create_users: true, can_manage_roles: false, can_impersonate: false });

    const create = findByType(element, UserCreateDialog);
    expect(create).toHaveLength(1);
    expect(create[0].props.canAssignRole).toBe(false);
  });

  test("tombol izin hanya pada baris yang can_manage_permissions, bukan semua staf", async () => {
    const element = await renderPage({ can_create_users: true, can_manage_roles: true, can_impersonate: false });

    const dialogs = findByType(element, PermissionManageDialog);
    expect(dialogs.map((d) => d.props.ulid)).toEqual(["adm-1"]);
  });

  test("tombol Masuk sebagai hanya pada baris can_impersonate, dan kolomnya ikut abilities", async () => {
    const withAbility = await renderPage({ can_create_users: false, can_manage_roles: false, can_impersonate: true });
    expect(findByType(withAbility, ImpersonateUserDialog).map((d) => d.props.ulid)).toEqual(["warga-1"]);

    // Data baris identik (warga-1 tetap can_impersonate), abilities tidak: tidak ada tombol.
    const without = await renderPage({ can_create_users: false, can_manage_roles: false, can_impersonate: false });
    expect(findByType(without, ImpersonateUserDialog)).toHaveLength(0);
  });
});
