import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed, readJsonBody } from "@/lib/api/authed-proxy";

/** PUT/DELETE /api/entities/{ulid}/forms/{formUlid} (Phase 4 Tahap 5). */
type Props = { params: Promise<{ ulid: string; formUlid: string }> };

export async function PUT(request: Request, props: Props) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid, formUlid } = await props.params;
  const parsed = await readJsonBody(request);
  if (!parsed.ok) return parsed.response;

  return forwardAuthed("PUT", `/api/entities/${ulid}/forms/${formUlid}`, {
    body: parsed.body,
    failureMessage: "Gagal memperbarui formulir.",
  });
}

export async function DELETE(request: Request, props: Props) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid, formUlid } = await props.params;

  return forwardAuthed("DELETE", `/api/entities/${ulid}/forms/${formUlid}`, {
    failureMessage: "Gagal menghapus formulir.",
  });
}
