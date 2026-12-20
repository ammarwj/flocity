import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed } from "@/lib/api/authed-proxy";

/**
 * POST /api/auth/resend-verification — kirim ulang tautan verifikasi
 * untuk akun yang sedang masuk (`POST /api/auth/email/resend`, ber-token,
 * di-throttle `auth-resend` di API). Tanpa sesi → 401 dari
 * `forwardAuthed`; halaman menawarkan "Masuk" sebagai gantinya.
 */
export async function POST(request: Request) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  return forwardAuthed("POST", "/api/auth/email/resend", {
    failureMessage: "Tautan baru belum bisa dikirim. Coba lagi beberapa saat lagi.",
  });
}
