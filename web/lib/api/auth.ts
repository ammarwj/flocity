import "server-only";

import { apiFetchAuthed } from "@/lib/api/authed-client";
import type { AuthUser } from "@/lib/api/types";

/** GET /api/auth/me — dipakai dashboard untuk tahu "siapa saya" (CLAUDE.md
 * "wewenang datang dari izin per-anggota" — dicocokkan dengan `is_owner`
 * baris member, bukan dipakai sebagai sumber role sendiri). */
export async function getCurrentUser(): Promise<AuthUser> {
  const res = await apiFetchAuthed<{ user: AuthUser }>("/api/auth/me");
  return res.user;
}
