import { NextResponse } from "next/server";
import { apiFetchAuthed } from "@/lib/api/authed-client";
import { clearSession, readStashedAdminToken } from "@/lib/auth/session";
import { isSameOrigin } from "@/lib/auth/same-origin";

/** Mencabut token yang bukan milik `fc_at` (simpanan admin). Gagal = diabaikan. */
async function revokeToken(token: string): Promise<void> {
  const base = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!base) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set: lihat web/.env.example.");
  }
  try {
    await fetch(`${base}/api/auth/logout`, {
      method: "POST",
      cache: "no-store",
      headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
    });
  } catch {
    // API tidak terjangkau: cookie tetap dihapus di pemanggil.
  }
}

/**
 * POST /api/auth/logout. `apiFetchAuthed` sendiri sudah redirect ke
 * `/masuk` kalau tidak ada sesi — di Route Handler, `redirect()` Next.js
 * melempar exception khusus yang tidak masuk akal ditangkap di sini,
 * jadi logout dibungkus try/catch dan tetap membersihkan cookie apa pun
 * hasilnya: token kedaluwarsa yang gagal di-invalidate di API bukan
 * alasan membiarkan cookie-nya tetap hidup di browser.
 */
export async function POST(request: Request) {
  // Lapis kedua di belakang SameSite=Lax (lihat lib/auth/same-origin.ts).
  // Logout paksa dari situs lain memang "hanya" mengganggu, bukan mencuri
  // — tetapi ia tetap aksi yang mengubah keadaan, dan handler yang
  // dikecualikan hari ini adalah handler yang terlupa besok.
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  // Keluar saat "masuk sebagai" mengakhiri DUA sesi: akun yang sedang dipakai
  // dan token admin di simpanan. Simpanan dibaca sebelum `clearSession()`
  // menghapusnya, dan dicabut di API juga, bukan hanya dilupakan browser.
  const stashedAdminToken = await readStashedAdminToken();

  try {
    await apiFetchAuthed("/api/auth/logout", { method: "POST" });
  } catch {
    // Token sudah tidak valid di API — tetap lanjut bersihkan sesi lokal.
  }

  if (stashedAdminToken) {
    await revokeToken(stashedAdminToken);
  }

  await clearSession();

  return NextResponse.json({ ok: true });
}
