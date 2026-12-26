import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed, readFormBody } from "@/lib/api/authed-proxy";

type Props = { params: Promise<{ ulid: string }> };

/** Banner promo di profil publik: buat atau ubah (multipart, gambarnya opsional). */
export async function POST(request: Request, props: Props) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid } = await props.params;
  const form = await readFormBody(request);
  if (!form.ok) return form.response;

  return forwardAuthed("POST", `/api/entities/${encodeURIComponent(ulid)}/promo`, {
    body: form.body,
    failureMessage: "Gagal menyimpan promo.",
  });
}

/** Banner promo di profil publik: hapus beserta gambarnya. */
export async function DELETE(request: Request, props: Props) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid } = await props.params;

  return forwardAuthed("DELETE", `/api/entities/${encodeURIComponent(ulid)}/promo`, {
    failureMessage: "Gagal menghapus promo.",
  });
}
