import { NextResponse } from "next/server";
import { clearSession, readAccessToken } from "@/lib/auth/session";
import { siteUrl } from "@/lib/site-url";

/**
 * GET /api/auth/session-expired — tujuan `apiFetchAuthed` saat API
 * membalas 401, lalu diteruskan ke `/masuk`.
 *
 * KENAPA ADA: `proxy.ts` mengalihkan `/masuk` ke `/dashboard` setiap kali
 * cookie `fc_at` ada. Server component tidak boleh menghapus cookie, jadi
 * token yang dicabut di API (logout di perangkat lain, akun dinonaktifkan)
 * meninggalkan cookie yang masih hidup: `/dashboard` → 401 → `/masuk` →
 * proxy → `/dashboard` → … sampai browser menyerah dengan
 * ERR_TOO_MANY_REDIRECTS. Route Handler BOLEH menghapus cookie, jadi
 * pemutus loop-nya di sini.
 *
 * KENAPA GET TANPA `isSameOrigin`: ia dicapai lewat redirect server, dan
 * navigasi hasil redirect tidak membawa `Origin` yang bisa diperiksa.
 * Yang membuatnya aman adalah syarat penghapusannya: cookie hanya dihapus
 * kalau **API sendiri** menolak token itu (401 dari `/api/auth/me`).
 * Situs lain yang memancing korban membuka URL ini tidak bisa mengeluarkan
 * sesi yang masih sah — token sah dibalas 200, dan tidak ada yang dihapus.
 * Yang bisa ia hapus hanyalah token yang memang sudah mati.
 *
 * API tidak terjangkau → cookie TIDAK dihapus. Gangguan jaringan bukan
 * bukti token tidak sah, dan tidak ada loop yang perlu diputus: dashboard
 * yang gagal karena jaringan berakhir di layar error, bukan di 401.
 */
export async function GET() {
  const token = await readAccessToken();

  if (token) {
    const base = process.env.NEXT_PUBLIC_API_BASE_URL;
    if (!base) {
      throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set — lihat web/.env.example.");
    }

    let rejected = false;
    try {
      const res = await fetch(`${base}/api/auth/me`, {
        cache: "no-store",
        headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
      });
      rejected = res.status === 401;
    } catch {
      // API tidak terjangkau — lihat docblock, cookie dibiarkan.
    }

    if (rejected) await clearSession();
  }

  // 303: GET ke halaman masuk, apa pun method yang membawa ke sini.
  return NextResponse.redirect(siteUrl("/masuk"), 303);
}
