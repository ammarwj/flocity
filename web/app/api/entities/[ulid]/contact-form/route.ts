import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed, readJsonBody } from "@/lib/api/authed-proxy";

/** Menyalakan atau mematikan formulir kontak di profil publik. */
export async function PUT(request: Request, props: { params: Promise<{ ulid: string }> }) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid } = await props.params;
  const body = await readJsonBody(request);
  if (!body.ok) return body.response;

  return forwardAuthed("PUT", `/api/entities/${encodeURIComponent(ulid)}/contact-form`, {
    body: body.body,
    failureMessage: "Gagal mengubah formulir kontak.",
  });
}
