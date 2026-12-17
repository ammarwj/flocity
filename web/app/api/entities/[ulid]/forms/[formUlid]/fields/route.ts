import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed, readJsonBody } from "@/lib/api/authed-proxy";

/**
 * PUT /api/entities/{ulid}/forms/{formUlid}/fields — satu panggilan
 * untuk SELURUH susunan field (Phase 4 Tahap 5): susunan formulir
 * adalah satu keputusan, bukan CRUD per field.
 */
export async function PUT(
  request: Request,
  props: { params: Promise<{ ulid: string; formUlid: string }> }
) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid, formUlid } = await props.params;
  const parsed = await readJsonBody(request);
  if (!parsed.ok) return parsed.response;

  return forwardAuthed("PUT", `/api/entities/${ulid}/forms/${formUlid}/fields`, {
    body: parsed.body,
    failureMessage: "Gagal menyimpan susunan isian.",
  });
}
