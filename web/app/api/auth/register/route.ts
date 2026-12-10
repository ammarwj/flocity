import { NextResponse } from "next/server";
import { postAuthApi } from "@/lib/auth/auth-api";
import { writeSession } from "@/lib/auth/session";
import type { AuthTokenResponse } from "@/lib/api/types";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { extractClientIp, forwardedForHeader } from "@/lib/client-ip";

/**
 * POST /api/auth/register — lihat docblock di `app/api/auth/login/route.ts`
 * untuk pola umum Route Handler auth. Laravel membalas 201 (bukan 200),
 * ditangani sama seperti login karena `postAuthApi` hanya memeriksa
 * `res.ok` (2xx), bukan kode pastinya.
 */
export async function POST(request: Request) {
  // Lapis kedua di belakang SameSite=Lax (lihat lib/auth/same-origin.ts).
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const body = await request.json();

  const result = await postAuthApi<AuthTokenResponse>(
    "/api/auth/register",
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

  return NextResponse.json({ ok: true });
}
