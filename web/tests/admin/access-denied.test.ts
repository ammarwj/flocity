import { describe, expect, test, vi } from "vitest";
import { AccessDenied } from "@/components/admin/access-denied";
import { ApiError } from "@/lib/api/client";

/**
 * Cakupan minimal #2 Tahap 4b: gate `AccessDenied` halaman admin
 * (docs/phase4-progress.md "Tahap 4b"). `app/admin/pengguna/page.tsx`
 * dipilih sebagai representatif — SELURUH halaman admin di `app/admin/**`
 * mengikuti pola identik (`try { listAdminX(...) } catch (e) { if
 * (e instanceof ApiError && e.status === 403) return "forbidden" }`,
 * lihat docblock `AdminUsersPage`), jadi satu gate yang terbukti benar di
 * sini membuktikan bentuknya, bukan satu halaman spesifik.
 *
 * Dua subjek, PERSIS cakupan Tahap 4b:
 * - Akun BUKAN staf (API membalas 403) → "tidak berhak" DAN NOL data —
 *   dibuktikan dengan traversal pohon elemen React yang `AdminUsersPage`
 *   kembalikan (BUKAN `renderToStaticMarkup`: isinya memuat komponen
 *   client ber-hook (`UserStatusSelect`, dialog Base UI) yang tidak perlu
 *   di-render penuh untuk membuktikan gate-nya — cukup membuktikan
 *   `<Table>` TIDAK ADA di pohon sama sekali untuk kasus ini).
 * - Akun berizin (API membalas data) → `<Table>` ADA dan baris berisi
 *   data pengguna sungguhan, `AccessDenied` TIDAK ADA.
 *
 * Sabotase wajib (dibuktikan di laporan akhir): mengganti
 * `if (result === "forbidden")` jadi `if (false)` di
 * `app/admin/pengguna/page.tsx` membuat test "akun non-staf" merah
 * (`AccessDenied` hilang dari pohon, `Table` muncul memakai data yang
 * SEHARUSNYA tidak pernah diterima — `listAdminUsers` yang di-mock
 * sengaja melempar `ApiError` 403, jadi `result.data` tidak pernah ada
 * untuk ditampilkan; sabotase yang menghapus `catch`-nya justru membuat
 * test ini melempar unhandled rejection, bukan diam-diam hijau).
 */

vi.mock("@/lib/api/admin", () => ({
  listAdminUsers: vi.fn(),
}));
vi.mock("@/lib/api/auth", () => ({
  getCurrentUser: vi.fn(),
}));

type ReactLikeElement = {
  type: unknown;
  props: Record<string, unknown>;
};

function isElement(node: unknown): node is ReactLikeElement {
  return typeof node === "object" && node !== null && "type" in node && "props" in node;
}

/** Traversal murni pohon elemen — TIDAK memanggil render/hook apa pun. */
function findByType(node: unknown, type: unknown, found: ReactLikeElement[] = []): ReactLikeElement[] {
  if (Array.isArray(node)) {
    for (const child of node) findByType(child, type, found);
    return found;
  }
  if (!isElement(node)) return found;
  if (node.type === type) found.push(node);
  findByType(node.props.children, type, found);
  return found;
}

function collectStrings(node: unknown, acc: string[] = []): string[] {
  if (node === null || node === undefined || typeof node === "boolean") return acc;
  if (typeof node === "string" || typeof node === "number") {
    acc.push(String(node));
    return acc;
  }
  if (Array.isArray(node)) {
    for (const child of node) collectStrings(child, acc);
    return acc;
  }
  if (isElement(node)) collectStrings(node.props.children, acc);
  return acc;
}

describe("AccessDenied: halaman admin (app/admin/pengguna/page.tsx)", () => {
  test("akun BUKAN staf: 403 -> pesan tidak berhak, NOL data", async () => {
    const { listAdminUsers } = await import("@/lib/api/admin");
    const { getCurrentUser } = await import("@/lib/api/auth");
    vi.mocked(getCurrentUser).mockResolvedValue({
      id: "u1",
      name: "Pemilik Warung",
      email: "warung@contoh.id",
    } as never);
    vi.mocked(listAdminUsers).mockRejectedValue(new ApiError(403, "Anda tidak berhak."));

    const { default: AdminUsersPage } = await import("@/app/admin/pengguna/page");
    const element = await AdminUsersPage({
      searchParams: Promise.resolve({}),
    } as never);

    const denied = findByType(element, AccessDenied);
    expect(denied).toHaveLength(1);
    expect(denied[0].props.message).toBe("Anda tidak berhak melihat daftar pengguna.");

    // "nol data" — Table (dan isinya) TIDAK boleh ikut dirender sama
    // sekali untuk kasus ini, bukan dirender lalu disembunyikan CSS.
    const { Table } = await import("@/components/ui/table");
    expect(findByType(element, Table)).toHaveLength(0);

    // Baris khusus yang hanya mungkin muncul kalau data pengguna (yang
    // seharusnya tidak pernah diterima) ikut dirender.
    expect(collectStrings(element)).not.toContain("warung@contoh.id");
  });

  test("akun berizin: data pengguna sungguhan tampil, AccessDenied tidak muncul", async () => {
    const { listAdminUsers } = await import("@/lib/api/admin");
    const { getCurrentUser } = await import("@/lib/api/auth");
    const viewer = { id: "admin-1", name: "Admin Platform", email: "admin@contoh.id" };
    vi.mocked(getCurrentUser).mockResolvedValue(viewer as never);
    vi.mocked(listAdminUsers).mockResolvedValue({
      data: [
        {
          id: "admin-1",
          name: "Admin Platform",
          email: "admin@contoh.id",
          status: "active",
          platform_role: "admin",
          is_platform_staff: true,
          can_manage_permissions: false,
        },
      ],
      meta: { current_page: 1, last_page: 1, total: 1 },
      abilities: { can_create_users: false, can_manage_roles: false },
    } as never);

    const { default: AdminUsersPage } = await import("@/app/admin/pengguna/page");
    const element = await AdminUsersPage({
      searchParams: Promise.resolve({}),
    } as never);

    expect(findByType(element, AccessDenied)).toHaveLength(0);

    const { Table } = await import("@/components/ui/table");
    expect(findByType(element, Table).length).toBeGreaterThan(0);
    expect(collectStrings(element)).toContain("admin@contoh.id");
  });
});
