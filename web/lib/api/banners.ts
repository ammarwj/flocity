import "server-only";

import { apiFetchAuthed } from "@/lib/api/authed-client";
import type { EntityBanner } from "@/lib/api/types";

export type EntityBannerList = { data: EntityBanner[]; meta: { limit: number; used: number } };

/** Dashboard: semua banner sponsor entitas, termasuk yang ditolak dan sudah berakhir. */
export async function listBanners(ulid: string): Promise<EntityBannerList> {
  return apiFetchAuthed<EntityBannerList>(`/api/entities/${ulid}/advertisements`);
}
