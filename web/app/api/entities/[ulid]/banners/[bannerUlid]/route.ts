import { revalidateTag } from "next/cache";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed, readFormBody } from "@/lib/api/authed-proxy";

type Props = { params: Promise<{ ulid: string; bannerUlid: string }> };

async function bannerPath(props: Props): Promise<string> {
  const { ulid, bannerUlid } = await props.params;
  return `/api/entities/${encodeURIComponent(ulid)}/advertisements/${encodeURIComponent(bannerUlid)}`;
}

/** Banner sponsor: ubah (POST karena multipart). */
export async function POST(request: Request, props: Props) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const form = await readFormBody(request);
  if (!form.ok) return form.response;

  const response = await forwardAuthed("POST", await bannerPath(props), {
    body: form.body,
    failureMessage: "Gagal menyimpan banner.",
  });
  // Slot publik dicache: tanpa ini banner yang ditarik masih terlihat sebentar.
  if (response.ok) revalidateTag("ads", { expire: 0 });
  return response;
}

/** Banner sponsor: hapus beserta gambarnya. */
export async function DELETE(request: Request, props: Props) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const response = await forwardAuthed("DELETE", await bannerPath(props), {
    failureMessage: "Gagal menghapus banner.",
  });
  if (response.ok) revalidateTag("ads", { expire: 0 });
  return response;
}
