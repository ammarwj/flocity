import { NextResponse } from "next/server";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN } from "@/lib/api/authed-proxy";
import { readAccessToken, writeSession } from "@/lib/auth/session";
import type { AuthTokenResponse } from "@/lib/api/types";

/**
 * POST: akun hasil undangan yang masuk dengan kata sandi awal membuat
 * kata sandi sendiri. API mencabut token lama (`password_version`) dan
 * menerbitkan yang baru; token baru itu menggantikan cookie sesi.
 */
function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set: lihat web/.env.example.");
  }
  return baseUrl;
}

export async function POST(request: Request) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ ok: false, message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  let body: unknown;
  try {
    body = await request.json();
  } catch {
    return NextResponse.json({ ok: false, message: "Isi permintaan tidak valid." }, { status: 422 });
  }

  const res = await fetch(`${getApiBaseUrl()}/api/account/initial-password`, {
    method: "POST",
    cache: "no-store",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify(body),
  });

  const payload = (await res.json().catch(() => ({}))) as Partial<AuthTokenResponse> & {
    message?: string;
    errors?: Record<string, string[]>;
  };

  if (!res.ok || !payload.access_token || !payload.expires_in) {
    return NextResponse.json(
      { ok: false, message: payload.message ?? "Gagal menyimpan kata sandi.", errors: payload.errors },
      { status: res.ok ? 500 : res.status }
    );
  }

  await writeSession({ accessToken: payload.access_token, expiresIn: payload.expires_in });

  return NextResponse.json({
    ok: true,
    redirectTo: payload.user?.is_platform_staff ? "/admin" : "/dashboard",
  });
}
