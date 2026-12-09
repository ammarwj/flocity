/**
 * Tipe TypeScript cerminan `api/app/Http/Resources/Admin/*.php` dan
 * `api/app/Http/Controllers/Api/Admin/*.php` — diverifikasi langsung dari
 * kode PHP (CLAUDE.md, instruksi tugas: "Verifikasi dari sana, jangan
 * percaya docs/api-contract.md"). Dipisah dari `lib/api/types.ts` supaya
 * tidak bertabrakan dengan agent frontend lain yang memegang file itu.
 */

import type { ApiPaginationMeta, VerificationStatus } from "@/lib/api/types";

/** Dua role platform saja (CLAUDE.md "role platform dan role entitas
 * adalah dua sumbu terpisah") — tidak ada "content_operator" atau
 * "verification_officer" di sumbu ini, itu nama role ENTITAS lama yang
 * sudah tidak dipakai; wewenang sesungguhnya datang dari izin per-anggota. */
export type PlatformRoleSlug = "super_admin" | "admin";

/** GET /api/admin/users — cerminan `AdminUserResource`. */
export type AdminUser = {
  id: string;
  name: string;
  email: string;
  status: "active" | "suspended" | "banned" | string;
  platform_role: PlatformRoleSlug | null;
  is_platform_staff: boolean;
  created_at: string;
};

/** GET /api/admin/entities — cerminan `AdminEntityResource`. */
export type AdminEntity = {
  id: string;
  name: string;
  slug: string;
  status: "draft" | "published" | "unpublished" | "suspended" | string;
  primary_category: string | null;
  verification_status: VerificationStatus;
  created_at: string;
};

/** GET/POST/PUT /api/admin/categories — cerminan `AdminCategoryResource`. */
export type AdminCategory = {
  slug: string;
  name: string;
  parent: string | null;
  tint: string | null;
  sort_order: number;
  is_active: boolean;
};

/**
 * GET/PUT /api/admin/verifications — cerminan `AdminVerificationResource`.
 * `entity_verifications` tidak punya ulid sendiri (ERD §3, dicatat sebagai
 * gap di docblock resource PHP) — path param PUT adalah ulid ENTITASnya,
 * bukan baris verifikasi. Diteruskan apa adanya di sini.
 */
export type AdminVerification = {
  entity_id: string;
  entity_name: string;
  entity_slug: string;
  status: VerificationStatus | "suspended" | string;
  documents: unknown;
  notes: string | null;
  reviewed_by: string | null;
  reviewed_at: string | null;
  expires_at: string | null;
};

/** GET /api/admin/audit-logs — cerminan `AuditLogResource`. */
export type AuditLogEntry = {
  actor: string | null;
  actor_type: string;
  action: string;
  subject_type: string;
  changes: Record<string, unknown> | null;
  created_at: string;
};

export type AdminCollection<T> = {
  data: T[];
  meta: ApiPaginationMeta;
};

/**
 * PUT/DELETE /api/admin/users/{ulid}/permissions — `UserController` balas
 * manual `response()->json(['data' => [...]])`, bukan JsonResource.
 */
export type AdminPermissionSetResult = {
  data: { permission: string; effect: "grant" | "deny" };
};

export type AdminPermissionClearResult = {
  data: { permission: string; cleared: true };
};

/**
 * PUT /api/admin/regions/{level}/{code} — balas manual
 * `response()->json(['data' => ['code' => ..., 'name' => ...]])`.
 */
export type AdminRegionUpdateResult = {
  data: { code: string; name: string };
};

export type RegionLevel = "provinces" | "regencies" | "districts" | "villages";

/**
 * Permission platform yang bisa diberi/cabut super admin ke admin lewat
 * izin per-anggota (`PermissionSeeder` scope 'platform'). Daftar ini
 * HANYA untuk mengisi pilihan di UI — server tetap sumber kebenaran dan
 * menolak slug yang tidak dikenal (422, `PermissionOverrideService`).
 * Dikelompokkan sesuai docblock `PermissionSeeder`; kalau seeder berubah,
 * daftar ini ikut diperbarui.
 */
export const PLATFORM_PERMISSIONS: { slug: string; label: string }[] = [
  { slug: "users.view", label: "Melihat pengguna" },
  { slug: "users.manage", label: "Mengubah status akun" },
  { slug: "entities.view", label: "Melihat entitas" },
  { slug: "entities.manage", label: "Mengubah status entitas" },
  { slug: "categories.manage", label: "Mengelola kategori" },
  { slug: "regions.manage", label: "Mengelola data wilayah" },
  { slug: "verifications.manage", label: "Mengelola verifikasi" },
  { slug: "audit_logs.view", label: "Melihat audit log" },
  { slug: "public_services.manage", label: "Mengelola layanan publik" },
  { slug: "public_services.publish", label: "Menerbitkan layanan publik" },
];
