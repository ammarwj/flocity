import { NextResponse } from "next/server";
import { apiFetchAuthed } from "@/lib/api/authed-client";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { clearSession, restoreAdminSession } from "@/lib/auth/session";

/**
 * POST /api/auth/impersonation/stop. Tombol "Kembali ke akun admin" di banner
 * penyamaran, dan SATU-SATUNYA jalan kembali (muat ulang halaman tidak).
 *
 * Urutannya: token penyamaran dicabut di API (dan dicatat di audit log), lalu
 * token admin dari simpanan dikembalikan ke `fc_at`. Kalau simpanannya sudah
 * habis, sesi diakhiri seluruhnya: lebih baik masuk ulang daripada tertinggal
 * di akun orang lain.
 */
export async function POST(request: Request) {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  try {
    await apiFetchAuthed("/api/auth/impersonation/stop", { method: "POST" });
  } catch {
    // Token penyamaran sudah mati (kedaluwarsa, penyamar diturunkan): tidak
    // ada yang perlu dicabut, cookie tetap ditukar di bawah.
  }

  if (await restoreAdminSession()) {
    return NextResponse.json({ ok: true, redirectTo: "/admin/pengguna" });
  }

  await clearSession();
  return NextResponse.json({ ok: true, redirectTo: "/masuk" });
}
