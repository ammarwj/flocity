import "server-only";

import { apiFetchAuthed } from "@/lib/api/authed-client";
import type { PendingInvitation } from "@/lib/api/types";

/** Undangan pengelola yang belum dijawab pemilik sesi. */
export async function listPendingInvitations(): Promise<PendingInvitation[]> {
  const res = await apiFetchAuthed<{ data: PendingInvitation[] }>("/api/invitations");
  return res.data;
}
