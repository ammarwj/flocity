import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed } from "@/lib/api/authed-proxy";

/**
 * DELETE /api/submissions/{ulid} — hapus satu kiriman formulir.
 * PERMANEN; hanya owner entitas (diputuskan API, docs/phase4-progress.md
 * §0.0f).
 */
export async function DELETE(request: Request, props: { params: Promise<{ ulid: string }> }) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid } = await props.params;

  return forwardAuthed("DELETE", `/api/submissions/${ulid}`, {
    failureMessage: "Gagal menghapus kiriman.",
  });
}
