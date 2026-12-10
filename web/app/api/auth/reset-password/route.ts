import { NextResponse } from "next/server";
import { postAuthApi } from "@/lib/auth/auth-api";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { extractClientIp, forwardedForHeader } from "@/lib/client-ip";

/**
 * POST /api/auth/reset-password. Tidak menulis sesi — reset kata sandi
 * bukan login (AuthController@resetPassword hanya membalas pesan, tidak
 * menerbitkan token). User diarahkan ke `/masuk` sesudahnya di client.
 */
export async function POST(request: Request) {
  // Lapis kedua di belakang SameSite=Lax (lihat lib/auth/same-origin.ts).
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const body = await request.json();

  const result = await postAuthApi<{ message: string }>(
    "/api/auth/password/reset",
    body,
    forwardedForHeader(extractClientIp(request.headers))
  );

  if (!result.ok) {
    return NextResponse.json(
      { ok: false, message: result.message, errors: result.errors },
      { status: result.status }
    );
  }

  return NextResponse.json({ ok: true, message: result.data.message });
}
