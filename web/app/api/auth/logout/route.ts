import { NextResponse } from "next/server";
import { apiFetchAuthed } from "@/lib/api/authed-client";
import { clearSession } from "@/lib/auth/session";
import { isSameOrigin } from "@/lib/auth/same-origin";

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

  try {
    await apiFetchAuthed("/api/auth/logout", { method: "POST" });
  } catch {
    // Token sudah tidak valid di API — tetap lanjut bersihkan sesi lokal.
  }

  await clearSession();

  return NextResponse.json({ ok: true });
}
