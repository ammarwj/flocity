import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed } from "@/lib/api/authed-proxy";

/**
 * DELETE /api/invitations/{ulid}: tolak undangan pengelola. Hanya
 * undangan yang belum diterima; keanggotaan yang sudah berjalan tidak
 * bisa dihapus lewat jalur ini (API membalas 404).
 */
export async function DELETE(request: Request, props: { params: Promise<{ ulid: string }> }) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid } = await props.params;

  return forwardAuthed("DELETE", `/api/invitations/${ulid}`, {
    failureMessage: "Gagal menolak undangan.",
  });
}
