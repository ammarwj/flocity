import { describe, expect, test } from "vitest";
import {
  countEffective,
  groupPermissions,
  permissionChoice,
  permissionLabel,
  permissionStatus,
} from "@/lib/admin/platform-permissions";
import type { AdminUserPermission } from "@/lib/api/admin-types";

function perm(overrides: Partial<AdminUserPermission>): AdminUserPermission {
  return {
    slug: "categories.manage",
    description: "Mengelola kategori entitas",
    from_role: false,
    override: null,
    effective: false,
    delegable: true,
    ...overrides,
  };
}

describe("status izin di dialog /admin/pengguna", () => {
  /**
   * Nyala-mati dibaca dari `effective` (jawaban PermissionResolver), bukan
   * dihitung ulang. Pembanding: dua baris dengan from_role + override
   * IDENTIK tetapi `effective` berbeda harus menghasilkan nada berbeda.
   * Kalau dialog menghitung sendiri, keduanya akan sama.
   */
  test("nada mengikuti effective dari server, bukan hitungan ulang klien", () => {
    const serverOn = permissionStatus(perm({ from_role: true, override: null, effective: true }));
    const serverOff = permissionStatus(perm({ from_role: true, override: null, effective: false }));

    expect(serverOn.tone).toBe("on");
    expect(serverOff.tone).toBe("off");
  });

  test("menjelaskan asal izin aktif: dari role vs diberikan khusus", () => {
    expect(permissionStatus(perm({ from_role: true, effective: true })).text).toBe("Aktif dari role");
    expect(permissionStatus(perm({ override: "grant", effective: true })).text).toBe("Aktif, diberikan khusus");
  });

  test("larangan yang mengalahkan role disebut terang", () => {
    const overRole = permissionStatus(perm({ from_role: true, override: "deny", effective: false }));
    const plainDeny = permissionStatus(perm({ from_role: false, override: "deny", effective: false }));

    expect(overRole).toEqual({ text: "Dilarang khusus, walau role mengizinkan", tone: "denied" });
    expect(plainDeny.text).toBe("Dilarang khusus");
  });

  test("izin yang tidak bisa diberikan tidak pernah tampil sebagai pilihan aktif", () => {
    expect(permissionStatus(perm({ delegable: false, effective: false })).text).toBe(
      "Khusus Super Admin, tidak dapat diberikan"
    );
  });

  test("pilihan kontrol: tanpa izin khusus = ikuti role", () => {
    expect(permissionChoice(perm({ override: null }))).toBe("role");
    expect(permissionChoice(perm({ override: "grant" }))).toBe("grant");
    expect(permissionChoice(perm({ override: "deny" }))).toBe("deny");
  });

  test("izin baru tanpa label tetap tampil, memakai deskripsi database, di kelompok Lainnya", () => {
    const rows = [
      perm({ slug: "users.view", description: "x" }),
      perm({ slug: "izin.baru", description: "Mengelola hal baru" }),
    ];

    expect(permissionLabel(rows[1])).toBe("Mengelola hal baru");

    const groups = groupPermissions(rows);
    expect(groups.map((g) => g.title)).toEqual(["Pengguna dan audit", "Lainnya"]);
    expect(groups.flatMap((g) => g.rows).map((r) => r.slug)).toEqual(["users.view", "izin.baru"]);
  });

  test("kelompok kosong tidak dikembalikan", () => {
    const groups = groupPermissions([perm({ slug: "ads.manage" })]);
    expect(groups).toHaveLength(1);
    expect(groups[0].title).toBe("Iklan");
  });

  test("jumlah izin aktif menghitung 0 apa adanya", () => {
    expect(countEffective([perm({ effective: false })])).toBe(0);
    expect(countEffective([perm({ effective: true }), perm({ effective: false }), perm({ effective: true })])).toBe(2);
  });
});
