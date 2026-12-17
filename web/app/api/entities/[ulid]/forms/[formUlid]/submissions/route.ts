import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed, readJsonBody } from "@/lib/api/authed-proxy";

/**
 * DELETE /api/entities/{ulid}/forms/{formUlid}/submissions — hapus
 * kiriman sekaligus (`{ submissions: [ulid…] }`, maks 100). PERMANEN dan
 * data pribadi warga: gerbangnya kepemilikan (owner) di API, bukan di
 * sini — handler ini hanya meneruskan, dan menyampaikan 403 apa adanya.
 */
export async function DELETE(
  request: Request,
  props: { params: Promise<{ ulid: string; formUlid: string }> }
) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid, formUlid } = await props.params;
  const parsed = await readJsonBody(request);
  if (!parsed.ok) return parsed.response;

  return forwardAuthed("DELETE", `/api/entities/${ulid}/forms/${formUlid}/submissions`, {
    body: parsed.body,
    failureMessage: "Gagal menghapus kiriman.",
  });
}
