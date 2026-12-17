import "server-only";

import { apiFetchAuthed } from "@/lib/api/authed-client";
import type { ApiResource, EntityAnalytics } from "@/lib/api/types";

/**
 * GET /api/entities/{ulid}/analytics (Phase 4 Tahap 6). Tanpa `from`/`to`
 * server memakai jendela bawaannya dan mengembalikan `period` — itu
 * jangkar tanggal untuk preset, jadi web tidak menebak zona waktu.
 * Melempar `ApiError` 403 (dengan `feature` kalau batas paket).
 */
export async function getEntityAnalytics(
  ulid: string,
  range?: { from: string; to: string }
): Promise<EntityAnalytics> {
  const qs = range ? `?from=${range.from}&to=${range.to}` : "";
  const res = await apiFetchAuthed<ApiResource<EntityAnalytics>>(
    `/api/entities/${ulid}/analytics${qs}`
  );
  return res.data;
}
