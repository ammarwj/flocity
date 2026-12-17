import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed, readJsonBody } from "@/lib/api/authed-proxy";

/**
 * POST /api/entities/{ulid}/forms — buat formulir (Phase 4 Tahap 5).
 * Pola: `app/api/entities/[ulid]/catalog/route.ts`. `isSameOrigin`
 * WAJIB dan dipanggil di sini, bukan di helper.
 */
export async function POST(request: Request, props: { params: Promise<{ ulid: string }> }) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid } = await props.params;
  const parsed = await readJsonBody(request);
  if (!parsed.ok) return parsed.response;

  return forwardAuthed("POST", `/api/entities/${ulid}/forms`, {
    body: parsed.body,
    failureMessage: "Gagal membuat formulir.",
  });
}
