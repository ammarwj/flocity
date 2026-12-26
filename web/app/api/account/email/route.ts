import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed, readJsonBody } from "@/lib/api/authed-proxy";

/** PUT: ganti email akun selama belum dikonfirmasi (salah ketik saat daftar). */
export async function PUT(request: Request) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const parsed = await readJsonBody(request);
  if (!parsed.ok) return parsed.response;

  return forwardAuthed("PUT", "/api/account/email", {
    body: parsed.body,
    failureMessage: "Email belum bisa diganti. Coba lagi beberapa saat lagi.",
  });
}
