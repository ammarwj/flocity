import "server-only";

import { apiFetchAuthed } from "@/lib/api/authed-client";
import type {
  ApiCollection,
  ApiResource,
  EntityDashboard,
  EntityLinkAuthed,
  EntityLinkType,
  EntityLocationAuthed,
  EntityMember,
  PermissionClearResult,
  PermissionSetResult,
} from "@/lib/api/types";

/**
 * Pembungkus `apiFetchAuthed` khusus dashboard entitas
 * (docs/api-contract.md §6 "Dashboard entitas", diverifikasi dari
 * `api/app/Http/Controllers/Api/Entity*Controller.php`). Dipanggil
 * langsung dari server component halaman dashboard — tidak ada state
 * tersembunyi di sini, hanya path + bentuk response.
 */

export async function listEntities(): Promise<ApiCollection<EntityDashboard>> {
  return apiFetchAuthed<ApiCollection<EntityDashboard>>("/api/entities");
}

export async function getEntity(ulidOrSlug: string): Promise<EntityDashboard> {
  const res = await apiFetchAuthed<ApiResource<EntityDashboard>>(`/api/entities/${ulidOrSlug}`);
  return res.data;
}

export async function createEntity(input: {
  name: string;
  category: string;
  short_description?: string;
  agree_terms: true;
}): Promise<EntityDashboard> {
  const res = await apiFetchAuthed<ApiResource<EntityDashboard>>("/api/entities", {
    method: "POST",
    body: input,
  });
  return res.data;
}

export async function updateEntity(
  ulidOrSlug: string,
  input: {
    name?: string;
    category?: string;
    /** Mengganti seluruh kategori tambahan. */
    extra_categories?: string[];
    short_description?: string | null;
  }
): Promise<EntityDashboard> {
  const res = await apiFetchAuthed<ApiResource<EntityDashboard>>(`/api/entities/${ulidOrSlug}`, {
    method: "PUT",
    body: input,
  });
  return res.data;
}

export async function publishEntity(ulidOrSlug: string): Promise<EntityDashboard> {
  const res = await apiFetchAuthed<ApiResource<EntityDashboard>>(
    `/api/entities/${ulidOrSlug}/publish`,
    { method: "POST" }
  );
  return res.data;
}

export async function unpublishEntity(ulidOrSlug: string): Promise<EntityDashboard> {
  const res = await apiFetchAuthed<ApiResource<EntityDashboard>>(
    `/api/entities/${ulidOrSlug}/unpublish`,
    { method: "POST" }
  );
  return res.data;
}

export async function getEntityLocation(ulidOrSlug: string): Promise<EntityLocationAuthed> {
  const res = await apiFetchAuthed<ApiResource<EntityLocationAuthed>>(
    `/api/entities/${ulidOrSlug}/location`
  );
  return res.data;
}

export async function updateEntityLocation(
  ulidOrSlug: string,
  input: {
    address?: string | null;
    maps_url?: string | null;
    province_code?: string | null;
    regency_code?: string | null;
    district_code?: string | null;
    village_code?: string | null;
  }
): Promise<EntityLocationAuthed> {
  const res = await apiFetchAuthed<ApiResource<EntityLocationAuthed>>(
    `/api/entities/${ulidOrSlug}/location`,
    { method: "PUT", body: input }
  );
  return res.data;
}

/**
 * GET/PUT .../links. Dibungkus `{data: [...]}` — perilaku default
 * `JsonResource::collection()` Laravel, dikonfirmasi dari
 * `tests/Feature/EntityLocationLinkTest.php` (`assertJsonCount(2, 'data')`).
 */
export async function getEntityLinks(ulidOrSlug: string): Promise<EntityLinkAuthed[]> {
  const res = await apiFetchAuthed<ApiResource<EntityLinkAuthed[]>>(
    `/api/entities/${ulidOrSlug}/links`
  );
  return res.data;
}

export async function updateEntityLinks(
  ulidOrSlug: string,
  links: { type: EntityLinkType; value: string; label?: string | null }[]
): Promise<EntityLinkAuthed[]> {
  const res = await apiFetchAuthed<ApiResource<EntityLinkAuthed[]>>(
    `/api/entities/${ulidOrSlug}/links`,
    { method: "PUT", body: { links } }
  );
  return res.data;
}

export async function listEntityMembers(ulidOrSlug: string): Promise<EntityMember[]> {
  const res = await apiFetchAuthed<ApiResource<EntityMember[]>>(
    `/api/entities/${ulidOrSlug}/members`
  );
  return res.data;
}

/**
 * Undang pengelola lewat email. Email yang belum terdaftar dibuatkan akun
 * oleh API, dan tautan "buat kata sandi" dikirim ke email itu. `name`
 * hanya dipakai untuk akun yang baru dibuat.
 */
export async function inviteEntityMember(
  ulidOrSlug: string,
  email: string,
  name?: string
): Promise<EntityMember> {
  const res = await apiFetchAuthed<ApiResource<EntityMember>>(
    `/api/entities/${ulidOrSlug}/members`,
    { method: "POST", body: { email, ...(name ? { name } : {}) } }
  );
  return res.data;
}

/** DELETE .../members — `{member: ulid}` di BODY, bukan path (kontrak §6). */
export async function removeEntityMember(ulidOrSlug: string, memberUlid: string): Promise<void> {
  await apiFetchAuthed<void>(`/api/entities/${ulidOrSlug}/members`, {
    method: "DELETE",
    body: { member: memberUlid },
  });
}

export async function setMemberPermission(
  ulidOrSlug: string,
  memberUlid: string,
  input: { permission: string; effect: "grant" | "deny"; reason?: string }
): Promise<PermissionSetResult> {
  return apiFetchAuthed<PermissionSetResult>(
    `/api/entities/${ulidOrSlug}/members/${memberUlid}/permissions`,
    { method: "PUT", body: input }
  );
}

export async function clearMemberPermission(
  ulidOrSlug: string,
  memberUlid: string,
  permission: string
): Promise<PermissionClearResult> {
  return apiFetchAuthed<PermissionClearResult>(
    `/api/entities/${ulidOrSlug}/members/${memberUlid}/permissions`,
    { method: "DELETE", body: { permission } }
  );
}
