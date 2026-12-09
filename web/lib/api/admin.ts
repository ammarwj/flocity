import "server-only";

import { apiFetchAuthed } from "@/lib/api/authed-client";
import type { ApiResource } from "@/lib/api/types";
import type {
  AdminCategory,
  AdminCollection,
  AdminEntity,
  AdminPermissionClearResult,
  AdminPermissionSetResult,
  AdminRegionUpdateResult,
  AdminUser,
  AdminVerification,
  AuditLogEntry,
  PlatformRoleSlug,
  RegionLevel,
} from "@/lib/api/admin-types";

/**
 * Klien API dashboard admin platform. Semua lewat `apiFetchAuthed` —
 * endpoint ini berada di balik `auth:api` + middleware `platform.staff`
 * (api/routes/api.php), jadi tanpa sesi atau tanpa role platform akan
 * mendarat 401/403 yang ditangani di sana atau di pemanggil.
 */

function buildQuery(params: Record<string, string | undefined>): string {
  const qs = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value) qs.set(key, value);
  }
  const s = qs.toString();
  return s ? `?${s}` : "";
}

// --- Pengguna ---------------------------------------------------------

export async function listAdminUsers(params: {
  status?: string;
  platform_role?: string;
  page?: number;
} = {}): Promise<AdminCollection<AdminUser>> {
  return apiFetchAuthed<AdminCollection<AdminUser>>(
    `/api/admin/users${buildQuery({ status: params.status, platform_role: params.platform_role, page: params.page ? String(params.page) : undefined })}`
  );
}

export async function updateUserStatus(
  ulid: string,
  status: "active" | "suspended" | "banned"
): Promise<AdminUser> {
  const res = await apiFetchAuthed<ApiResource<AdminUser>>(
    `/api/admin/users/${ulid}/status`,
    { method: "PUT", body: { status } }
  );
  return res.data;
}

/** null mencabut role platform (jadi user biasa). Super admin saja (API). */
export async function updateUserPlatformRole(
  ulid: string,
  platformRole: PlatformRoleSlug | null
): Promise<AdminUser> {
  const res = await apiFetchAuthed<ApiResource<AdminUser>>(
    `/api/admin/users/${ulid}/platform-role`,
    { method: "PUT", body: { platform_role: platformRole } }
  );
  return res.data;
}

export async function setUserPermission(
  ulid: string,
  permission: string,
  effect: "grant" | "deny",
  reason?: string
): Promise<AdminPermissionSetResult> {
  return apiFetchAuthed<AdminPermissionSetResult>(
    `/api/admin/users/${ulid}/permissions`,
    { method: "PUT", body: { permission, effect, reason } }
  );
}

export async function clearUserPermission(
  ulid: string,
  permission: string
): Promise<AdminPermissionClearResult> {
  return apiFetchAuthed<AdminPermissionClearResult>(
    `/api/admin/users/${ulid}/permissions`,
    { method: "DELETE", body: { permission } }
  );
}

// --- Entitas ------------------------------------------------------------

export async function listAdminEntities(params: {
  status?: string;
  page?: number;
} = {}): Promise<AdminCollection<AdminEntity>> {
  return apiFetchAuthed<AdminCollection<AdminEntity>>(
    `/api/admin/entities${buildQuery({ status: params.status, page: params.page ? String(params.page) : undefined })}`
  );
}

export async function updateEntityStatus(
  ulid: string,
  status: "draft" | "published" | "unpublished" | "suspended"
): Promise<AdminEntity> {
  const res = await apiFetchAuthed<ApiResource<AdminEntity>>(
    `/api/admin/entities/${ulid}/status`,
    { method: "PUT", body: { status } }
  );
  return res.data;
}

// --- Kategori -------------------------------------------------------------

export async function listAdminCategories(params: { page?: number } = {}): Promise<
  AdminCollection<AdminCategory>
> {
  return apiFetchAuthed<AdminCollection<AdminCategory>>(
    `/api/admin/categories${buildQuery({ page: params.page ? String(params.page) : undefined })}`
  );
}

export async function createAdminCategory(input: {
  slug: string;
  name: string;
  parent?: string | null;
  tint?: string | null;
  sort_order?: number;
  is_active?: boolean;
}): Promise<AdminCategory> {
  const res = await apiFetchAuthed<ApiResource<AdminCategory>>("/api/admin/categories", {
    method: "POST",
    body: input,
  });
  return res.data;
}

export async function updateAdminCategory(
  slug: string,
  input: Partial<{
    slug: string;
    name: string;
    parent: string | null;
    tint: string | null;
    sort_order: number;
    is_active: boolean;
  }>
): Promise<AdminCategory> {
  const res = await apiFetchAuthed<ApiResource<AdminCategory>>(`/api/admin/categories/${slug}`, {
    method: "PUT",
    body: input,
  });
  return res.data;
}

// --- Verifikasi -----------------------------------------------------------

export async function listAdminVerifications(params: { status?: string; page?: number } = {}): Promise<
  AdminCollection<AdminVerification>
> {
  return apiFetchAuthed<AdminCollection<AdminVerification>>(
    `/api/admin/verifications${buildQuery({ status: params.status, page: params.page ? String(params.page) : undefined })}`
  );
}

/** Path param-nya ulid ENTITAS, bukan baris verifikasi (lihat admin-types.ts). */
export async function decideVerification(
  entityUlid: string,
  decision: "verified" | "rejected" | "suspended" | "pending",
  notes?: string
): Promise<AdminVerification> {
  const res = await apiFetchAuthed<ApiResource<AdminVerification>>(
    `/api/admin/verifications/${entityUlid}`,
    { method: "PUT", body: { decision, notes } }
  );
  return res.data;
}

// --- Audit log --------------------------------------------------------------

export async function listAuditLogs(params: {
  subject_type?: string;
  action?: string;
  page?: number;
} = {}): Promise<AdminCollection<AuditLogEntry>> {
  return apiFetchAuthed<AdminCollection<AuditLogEntry>>(
    `/api/admin/audit-logs${buildQuery({
      subject_type: params.subject_type,
      action: params.action,
      page: params.page ? String(params.page) : undefined,
    })}`
  );
}

// --- Wilayah ------------------------------------------------------------

export async function updateRegionName(
  level: RegionLevel,
  code: string,
  name: string
): Promise<AdminRegionUpdateResult> {
  return apiFetchAuthed<AdminRegionUpdateResult>(`/api/admin/regions/${level}/${code}`, {
    method: "PUT",
    body: { name },
  });
}
