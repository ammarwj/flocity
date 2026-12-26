import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed } from "@/lib/api/authed-proxy";

/**
 * POST /api/invoices/{ulid}/payment: lanjutkan pembayaran atau ganti
 * metodenya. `invoice` di balasan bisa berbeda dari yang diminta, karena
 * metode yang sudah dipilih hanya bisa diganti lewat tagihan pengganti.
 */
export async function POST(request: Request, props: { params: Promise<{ ulid: string }> }) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { ulid } = await props.params;

  return forwardAuthed("POST", `/api/invoices/${encodeURIComponent(ulid)}/payment`, {
    failureMessage: "Metode bayar belum bisa diganti. Coba beberapa saat lagi.",
  });
}
