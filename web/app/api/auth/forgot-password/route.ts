import { NextResponse } from "next/server";
import { postAuthApi } from "@/lib/auth/auth-api";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { extractClientIp, forwardedForHeader } from "@/lib/client-ip";

/**
 * POST /api/auth/forgot-password. Balasan API selalu 200 dengan pesan
 * generik (anti user-enumeration, AuthController@forgotPassword) — Route
 * Handler ini hanya meneruskannya, tidak menambah logika baru.
 */
export async function POST(request: Request) {
  // Lapis kedua di belakang SameSite=Lax (lihat lib/auth/same-origin.ts).
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const body = await request.json();

  const result = await postAuthApi<{ message: string }>(
    "/api/auth/password/forgot",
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

  return NextResponse.json({ ok: true, message: result.data.message });
}
