import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed, readFormBody } from "@/lib/api/authed-proxy";

/** Sub halaman profil: tambah (multipart, gambarnya opsional). */
export async function POST(request: Request, props: { params: Promise<{ ulid: string }> }) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid } = await props.params;
  const form = await readFormBody(request);
  if (!form.ok) return form.response;

  return forwardAuthed("POST", `/api/entities/${encodeURIComponent(ulid)}/pages`, {
    body: form.body,
    failureMessage: "Gagal menambah halaman.",
  });
}
