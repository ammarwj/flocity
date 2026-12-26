import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed, readJsonBody } from "@/lib/api/authed-proxy";

type Props = { params: Promise<{ ulid: string }> };

/** Tombol khusus di profil publik: simpan. */
export async function PUT(request: Request, props: Props) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid } = await props.params;
  const body = await readJsonBody(request);
  if (!body.ok) return body.response;

  return forwardAuthed("PUT", `/api/entities/${encodeURIComponent(ulid)}/cta`, {
    body: body.body,
    failureMessage: "Gagal menyimpan tombol.",
  });
}

/** Tombol khusus di profil publik: hapus. */
export async function DELETE(request: Request, props: Props) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid } = await props.params;

  return forwardAuthed("DELETE", `/api/entities/${encodeURIComponent(ulid)}/cta`, {
    failureMessage: "Gagal menghapus tombol.",
  });
}
