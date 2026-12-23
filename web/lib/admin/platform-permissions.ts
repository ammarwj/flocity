import type { AdminUserPermission } from "@/lib/api/admin-types";

/**
 * Tampilan izin platform di dialog /admin/pengguna.
 *
 * DAFTAR izinnya datang dari API (`GET /api/admin/users/{ulid}/permissions`,
 * dibaca dari tabel `permissions`), bukan dari berkas ini. Yang ada di sini
 * hanya kata-kata untuk manusia: label dalam bahasa pengguna nonteknis dan
 * pengelompokan. Izin yang belum punya label tetap tampil, memakai
 * deskripsi dari database dan masuk kelompok "Lainnya", jadi izin baru di
 * seeder tidak pernah hilang dari dialog (daftar tulis-tangan yang lama
 * tertinggal tujuh izin tanpa ada yang sadar).
 */

type PermissionCopy = { label: string; group: PermissionGroupKey };

export type PermissionGroupKey =
  | "users"
  | "directory"
  | "public"
  | "money"
  | "ads"
  | "other";

const GROUP_TITLES: Record<PermissionGroupKey, string> = {
  users: "Pengguna dan audit",
  directory: "Direktori dan verifikasi",
  public: "Layanan publik dan FAQ",
  money: "Paket dan pembayaran",
  ads: "Iklan",
  other: "Lainnya",
};

const GROUP_ORDER: PermissionGroupKey[] = ["users", "directory", "public", "money", "ads", "other"];

const COPY: Record<string, PermissionCopy> = {
  "users.view": { label: "Melihat daftar pengguna", group: "users" },
  "users.manage": { label: "Menonaktifkan atau memblokir akun", group: "users" },
  "users.create": { label: "Menambah pengguna baru", group: "users" },
  "users.platform_role.manage": { label: "Mengangkat dan menurunkan admin", group: "users" },
  "audit_logs.view": { label: "Melihat catatan aktivitas", group: "users" },
  "entities.view": { label: "Melihat semua entitas", group: "directory" },
  "entities.manage": { label: "Mengubah status publikasi entitas", group: "directory" },
  "verifications.manage": { label: "Memutuskan verifikasi entitas", group: "directory" },
  "categories.manage": { label: "Mengelola kategori", group: "directory" },
  "regions.manage": { label: "Mengelola data wilayah", group: "directory" },
  "public_services.manage": { label: "Menyusun data layanan publik", group: "public" },
  "public_services.publish": { label: "Menerbitkan layanan publik", group: "public" },
  "faqs.manage": { label: "Mengelola FAQ beranda", group: "public" },
  "plans.view": { label: "Melihat paket dan harga", group: "money" },
  "plans.manage": { label: "Mengubah paket, harga, dan batas", group: "money" },
  "payments.view": { label: "Melihat transaksi pembayaran", group: "money" },
  "discount_codes.manage": { label: "Mengelola kode diskon", group: "money" },
  "ads.manage": { label: "Mengelola pengiklan dan iklan", group: "ads" },
  "ads.publish": { label: "Menayangkan iklan", group: "ads" },
};

export function permissionLabel(row: Pick<AdminUserPermission, "slug" | "description">): string {
  return COPY[row.slug]?.label ?? (row.description.trim() || row.slug);
}

export type PermissionGroup = {
  key: PermissionGroupKey;
  title: string;
  rows: AdminUserPermission[];
};

/** Kelompok kosong tidak dikembalikan (panel kosong tidak menyisakan judul sendirian). */
export function groupPermissions(rows: AdminUserPermission[]): PermissionGroup[] {
  const buckets = new Map<PermissionGroupKey, AdminUserPermission[]>();
  for (const row of rows) {
    const key = COPY[row.slug]?.group ?? "other";
    buckets.set(key, [...(buckets.get(key) ?? []), row]);
  }
  return GROUP_ORDER.filter((key) => buckets.has(key)).map((key) => ({
    key,
    title: GROUP_TITLES[key],
    rows: buckets.get(key)!,
  }));
}

/** Pilihan di kontrol tiga posisi. "role" = tidak ada izin khusus. */
export type PermissionChoice = "role" | "grant" | "deny";

export function permissionChoice(row: Pick<AdminUserPermission, "override">): PermissionChoice {
  return row.override ?? "role";
}

export type PermissionStatus = { text: string; tone: "on" | "off" | "denied" };

/**
 * Kalimat status satu izin. Nyala-matinya dari `effective` yang API
 * hitung, BUKAN diturunkan ulang dari `from_role` + `override` di sini
 * (presedens deny > grant > role hanya hidup di `PermissionResolver`).
 * `from_role`/`override` hanya dipakai untuk menjelaskan ASALNYA.
 */
export function permissionStatus(
  row: Pick<AdminUserPermission, "effective" | "from_role" | "override" | "delegable">
): PermissionStatus {
  if (!row.delegable) {
    return { text: "Khusus Super Admin, tidak dapat diberikan", tone: "off" };
  }
  if (row.effective) {
    return row.override === "grant"
      ? { text: "Aktif, diberikan khusus", tone: "on" }
      : { text: "Aktif dari role", tone: "on" };
  }
  if (row.override === "deny") {
    return row.from_role
      ? { text: "Dilarang khusus, walau role mengizinkan", tone: "denied" }
      : { text: "Dilarang khusus", tone: "denied" };
  }
  return { text: "Tidak aktif", tone: "off" };
}

export function countEffective(rows: Pick<AdminUserPermission, "effective">[]): number {
  return rows.filter((row) => row.effective).length;
}
