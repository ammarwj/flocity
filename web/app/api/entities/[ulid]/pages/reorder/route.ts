import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed, readJsonBody } from "@/lib/api/authed-proxy";

/** Sub halaman profil: simpan urutan, `{items: [ulid, ...]}`. */
export async function PUT(request: Request, props: { params: Promise<{ ulid: string }> }) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid } = await props.params;
  const json = await readJsonBody(request);
  if (!json.ok) return json.response;

  return forwardAuthed("PUT", `/api/entities/${encodeURIComponent(ulid)}/pages/reorder`, {
    body: json.body,
    failureMessage: "Gagal menyimpan urutan.",
  });
}
