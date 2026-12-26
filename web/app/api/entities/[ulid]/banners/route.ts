import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed, readFormBody } from "@/lib/api/authed-proxy";

/**
 * Banner sponsor dari pemilik entitas: tambah (multipart). Alamatnya
 * "banners", bukan "advertisements": browser yang memanggilnya, dan pemblokir
 * iklan menghadang alamat berkata "advert". Slot publik tidak perlu
 * disegarkan, karena banner baru menunggu persetujuan admin.
 */
export async function POST(request: Request, props: { params: Promise<{ ulid: string }> }) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid } = await props.params;
  const form = await readFormBody(request);
  if (!form.ok) return form.response;

  return forwardAuthed("POST", `/api/entities/${encodeURIComponent(ulid)}/advertisements`, {
    body: form.body,
    failureMessage: "Gagal menambah banner.",
  });
}
