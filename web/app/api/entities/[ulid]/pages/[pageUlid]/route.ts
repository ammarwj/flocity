import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed, readFormBody } from "@/lib/api/authed-proxy";

type Props = { params: Promise<{ ulid: string; pageUlid: string }> };

async function pagePath(props: Props): Promise<string> {
  const { ulid, pageUlid } = await props.params;
  return `/api/entities/${encodeURIComponent(ulid)}/pages/${encodeURIComponent(pageUlid)}`;
}

/** Sub halaman profil: ubah (POST karena multipart). */
export async function POST(request: Request, props: Props) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const form = await readFormBody(request);
  if (!form.ok) return form.response;

  return forwardAuthed("POST", await pagePath(props), {
    body: form.body,
    failureMessage: "Gagal menyimpan halaman.",
  });
}

/** Sub halaman profil: hapus beserta gambarnya. */
export async function DELETE(request: Request, props: Props) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  return forwardAuthed("DELETE", await pagePath(props), { failureMessage: "Gagal menghapus halaman." });
}
