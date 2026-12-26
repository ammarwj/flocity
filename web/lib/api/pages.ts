import "server-only";

import { apiFetchAuthed } from "@/lib/api/authed-client";
import { apiGet } from "@/lib/api/client";
import { forwardedForHeader } from "@/lib/client-ip";
import type { ApiResource, EntityPage } from "@/lib/api/types";

export type EntityPageList = { data: EntityPage[]; meta: { enabled: boolean; max: number } };

/** Dashboard: semua sub halaman tersimpan, termasuk yang disembunyikan paket. */
export async function listPages(ulid: string): Promise<EntityPageList> {
  return apiFetchAuthed<EntityPageList>(`/api/entities/${ulid}/pages`);
}

/** Publik, 404 kalau tidak ada atau paket tidak mencakup. `clientIp` untuk limiter per IP. */
export async function getPublicPage(
  entitySlug: string,
  pageSlug: string,
  clientIp: string | null
): Promise<EntityPage> {
  const res = await apiGet<ApiResource<EntityPage>>(
    `/api/entities/${encodeURIComponent(entitySlug)}/public/pages/${encodeURIComponent(pageSlug)}`,
    { headers: forwardedForHeader(clientIp) }
  );
  return res.data;
}
