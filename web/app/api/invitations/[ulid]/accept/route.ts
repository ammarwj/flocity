import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed } from "@/lib/api/authed-proxy";

/**
 * POST /api/invitations/{ulid}/accept: terima undangan pengelola. API
 * hanya menemukan undangan milik pemilik token (404 untuk milik orang
 * lain) dan menolak sesi "masuk sebagai" (403).
 */
export async function POST(request: Request, props: { params: Promise<{ ulid: string }> }) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid } = await props.params;

  return forwardAuthed("POST", `/api/invitations/${ulid}/accept`, {
    failureMessage: "Gagal menerima undangan.",
  });
}
