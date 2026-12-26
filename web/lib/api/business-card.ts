import "server-only";

import { apiFetchAuthed } from "@/lib/api/authed-client";
import type { BusinessCardResponse } from "@/lib/business-card";

/** Kartu tersimpan, atau kartu awal dari isi profil (`saved: false`). */
export async function getBusinessCard(ulid: string): Promise<BusinessCardResponse> {
  return apiFetchAuthed<BusinessCardResponse>(`/api/entities/${encodeURIComponent(ulid)}/business-card`);
}
