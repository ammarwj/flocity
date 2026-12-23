import { NextResponse } from "next/server";
import { postPublicApi } from "@/lib/api/public-api";
import { writeSession } from "@/lib/auth/session";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { extractClientIp, forwardedForHeader } from "@/lib/client-ip";
import type { AuthTokenResponse } from "@/lib/api/types";

/**
 * POST: akun yang dibuat dari undangan membuat kata sandi lewat tautan
 * email. API menerima undangannya sekaligus dan menerbitkan token; di sini
 * token itu ditaruh di cookie httpOnly (sama seperti masuk), lalu pengguna
 * dibawa langsung ke entitas yang ia kelola.
 */
export async function POST(request: Request, props: { params: Promise<{ token: string }> }) {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const { token } = await props.params;
  let body: unknown;
  try {
    body = await request.json();
  } catch {
    return NextResponse.json({ ok: false, message: "Isi permintaan tidak valid." }, { status: 422 });
  }

  const result = await postPublicApi<AuthTokenResponse & { entity_id: string }>(
    `/api/invitation-links/${encodeURIComponent(token)}/complete`,
    body,
    forwardedForHeader(extractClientIp(request.headers))
  );

  if (!result.ok) {
    return NextResponse.json(
      { ok: false, message: result.message, errors: result.errors },
      { status: result.status }
    );
  }

  await writeSession({ accessToken: result.data.access_token, expiresIn: result.data.expires_in });

  return NextResponse.json({ ok: true, redirectTo: `/dashboard/entitas/${result.data.entity_id}` });
}
