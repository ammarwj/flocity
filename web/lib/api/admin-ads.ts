import "server-only";

import { apiFetchAuthed } from "@/lib/api/authed-client";
import type { ApiResource } from "@/lib/api/types";
import type {
  AdminAdvertisement,
  AdminAdvertisementInput,
  AdminAdvertisementList,
  AdminAdvertisementStats,
  AdminAdvertiser,
  AdminAdvertiserInput,
  AdminCollection,
} from "@/lib/api/admin-types";

/**
 * Klien API iklan admin platform (Phase 4 Tahap 7). Semua lewat
 * `apiFetchAuthed`; gerbangnya `platform.staff` lalu `ads.manage` /
 * `ads.publish` di `AdvertisementPolicy` — 403 ditangani pemanggil.
 * Unggah banner TIDAK lewat sini (multipart): lihat
 * `app/api/admin/advertisements/[ulid]/image/route.ts`.
 */

function buildQuery(params: Record<string, string | undefined>): string {
  const qs = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value) qs.set(key, value);
  }
  const s = qs.toString();
  return s ? `?${s}` : "";
}

// --- Pengiklan ---------------------------------------------------------

export async function listAdvertisers(params: { page?: number } = {}): Promise<AdminCollection<AdminAdvertiser>> {
  return apiFetchAuthed<AdminCollection<AdminAdvertiser>>(
    `/api/admin/advertisers${buildQuery({ page: params.page && params.page > 1 ? String(params.page) : undefined })}`
  );
}

export async function createAdvertiser(input: AdminAdvertiserInput): Promise<AdminAdvertiser> {
  const res = await apiFetchAuthed<ApiResource<AdminAdvertiser>>("/api/admin/advertisers", {
    method: "POST",
    body: input,
  });
  return res.data;
}

export async function updateAdvertiser(ulid: string, input: AdminAdvertiserInput): Promise<AdminAdvertiser> {
  const res = await apiFetchAuthed<ApiResource<AdminAdvertiser>>(`/api/admin/advertisers/${ulid}`, {
    method: "PUT",
    body: input,
  });
  return res.data;
}

export async function deleteAdvertiser(ulid: string): Promise<void> {
  await apiFetchAuthed<void>(`/api/admin/advertisers/${ulid}`, { method: "DELETE" });
}

// --- Iklan -------------------------------------------------------------

export async function listAdvertisements(params: {
  status?: string;
  placement?: string;
  advertiser?: string;
  page?: number;
} = {}): Promise<AdminAdvertisementList> {
  return apiFetchAuthed<AdminAdvertisementList>(
    `/api/admin/advertisements${buildQuery({
      status: params.status,
      placement: params.placement,
      advertiser: params.advertiser,
      page: params.page && params.page > 1 ? String(params.page) : undefined,
    })}`
  );
}

export async function getAdvertisement(ulid: string): Promise<AdminAdvertisement> {
  const res = await apiFetchAuthed<ApiResource<AdminAdvertisement>>(`/api/admin/advertisements/${ulid}`);
  return res.data;
}

export async function createAdvertisement(input: AdminAdvertisementInput): Promise<AdminAdvertisement> {
  const res = await apiFetchAuthed<ApiResource<AdminAdvertisement>>("/api/admin/advertisements", {
    method: "POST",
    body: input,
  });
  return res.data;
}

export async function updateAdvertisement(
  ulid: string,
  input: Partial<AdminAdvertisementInput>
): Promise<AdminAdvertisement> {
  const res = await apiFetchAuthed<ApiResource<AdminAdvertisement>>(`/api/admin/advertisements/${ulid}`, {
    method: "PUT",
    body: input,
  });
  return res.data;
}

export async function deleteAdvertisement(ulid: string): Promise<void> {
  await apiFetchAuthed<void>(`/api/admin/advertisements/${ulid}`, { method: "DELETE" });
}

export async function publishAdvertisement(ulid: string): Promise<AdminAdvertisement> {
  const res = await apiFetchAuthed<ApiResource<AdminAdvertisement>>(
    `/api/admin/advertisements/${ulid}/publish`,
    { method: "POST" }
  );
  return res.data;
}

export async function pauseAdvertisement(ulid: string): Promise<AdminAdvertisement> {
  const res = await apiFetchAuthed<ApiResource<AdminAdvertisement>>(
    `/api/admin/advertisements/${ulid}/pause`,
    { method: "POST" }
  );
  return res.data;
}

export async function rejectAdvertisement(ulid: string, reason: string): Promise<void> {
  await apiFetchAuthed(`/api/admin/advertisements/${ulid}/reject`, { method: "POST", body: { reason } });
}

export async function getAdvertisementStats(ulid: string): Promise<AdminAdvertisementStats> {
  const res = await apiFetchAuthed<ApiResource<AdminAdvertisementStats>>(
    `/api/admin/advertisements/${ulid}/stats`
  );
  return res.data;
}
