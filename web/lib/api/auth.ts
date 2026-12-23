import "server-only";

import { cache } from "react";
import { apiFetchAuthed } from "@/lib/api/authed-client";
import type { AuthUser, Impersonator } from "@/lib/api/types";

/**
 * GET /api/auth/me, sekali per request render. Blok akun di sidebar dan
 * banner penyamaran sama-sama membutuhkannya; tanpa `cache` keduanya
 * menembak API sendiri-sendiri (`no-store` tidak pernah di-dedupe).
 */
export const getSession = cache(async (): Promise<{ user: AuthUser; impersonator: Impersonator | null }> => {
  const res = await apiFetchAuthed<{ user: AuthUser; impersonator?: Impersonator | null }>("/api/auth/me");
  return { user: res.user, impersonator: res.impersonator ?? null };
});

/** GET /api/auth/me — dipakai dashboard untuk tahu "siapa saya" (CLAUDE.md
 * "wewenang datang dari izin per-anggota" — dicocokkan dengan `is_owner`
 * baris member, bukan dipakai sebagai sumber role sendiri). */
export async function getCurrentUser(): Promise<AuthUser> {
  return (await getSession()).user;
}
