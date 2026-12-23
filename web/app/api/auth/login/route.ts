import { NextResponse } from "next/server";
import { postAuthApi } from "@/lib/auth/auth-api";
import { writeSession } from "@/lib/auth/session";
import type { AuthTokenResponse } from "@/lib/api/types";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { extractClientIp, forwardedForHeader } from "@/lib/client-ip";

/**
 * POST /api/auth/login (Route Handler Next.js, BUKAN endpoint Laravel).
 * Menerima form data dari `app/masuk/page.tsx`, memanggil
 * `api.flocity.id/api/auth/login`, lalu menaruh token di cookie httpOnly
 * lewat `writeSession` — browser tidak pernah melihat token mentah
 * (CLAUDE.md "Auth lintas origin: JWT bearer" + `lib/auth/session.ts`).
 *
 * 401 dari Laravel untuk email/password salah SENGAJA diteruskan sebagai
 * pesan generik yang sama (anti-enumeration, lihat AuthController@login) —
 * tidak ada percabangan di sini yang mencoba membedakannya.
 */
export async function POST(request: Request) {
  // Lapis kedua di belakang SameSite=Lax (lihat lib/auth/same-origin.ts).
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const body = await request.json();

  const result = await postAuthApi<AuthTokenResponse>(
    "/api/auth/login",
    body,
    forwardedForHeader(extractClientIp(request.headers))
  );

  if (!result.ok) {
    if (result.status === 429) {
      return NextResponse.json(
        { ok: false, message: "Terlalu banyak percobaan. Coba lagi beberapa saat lagi." },
        { status: 429 }
      );
    }
    return NextResponse.json(
      { ok: false, message: result.message, errors: result.errors },
      { status: result.status }
    );
  }

  await writeSession({
    accessToken: result.data.access_token,
    expiresIn: result.data.expires_in,
  });

  // Tujuan sesudah masuk diputuskan dari flag turunan server
  // (`is_platform_staff`), bukan dari nama role di klien. Staf platform
  // tidak wajib punya entitas, jadi `/dashboard` ("Entitas Saya") bukan
  // rumah mereka.
  // Akun hasil undangan yang masih memakai kata sandi awal tidak boleh ke
  // mana pun sebelum membuat kata sandi sendiri (API pun menolaknya).
  return NextResponse.json({
    ok: true,
    redirectTo: result.data.user.must_change_password
      ? "/sandi-baru"
      : result.data.user.is_platform_staff
        ? "/admin"
        : "/dashboard",
  });
}
