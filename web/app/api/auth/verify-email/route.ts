import { NextResponse } from "next/server";
import { postAuthApi } from "@/lib/auth/auth-api";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { extractClientIp, forwardedForHeader } from "@/lib/client-ip";
import { parseVerifyLink, verifyApiPath } from "@/lib/auth/verify-link";

/**
 * POST /api/auth/verify-email — dipanggil halaman `/verifikasi-email`
 * dengan bagian-bagian tautan dari email. Tidak butuh sesi: orang bisa
 * membuka tautan di ponsel yang belum pernah masuk. Keabsahan tanda
 * tangan diputuskan API; di sini hanya bentuknya (`parseVerifyLink`).
 */
export async function POST(request: Request) {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  let body: Record<string, unknown> = {};
  try {
    body = (await request.json()) as Record<string, unknown>;
  } catch {
    // ditangani sebagai tautan tidak valid di bawah
  }

  const link = parseVerifyLink(body);
  if (!link) {
    return NextResponse.json({ ok: false, reason: "invalid", message: "Tautan tidak lengkap." }, { status: 422 });
  }

  const result = await postAuthApi<{ message: string }>(
    verifyApiPath(link),
    {},
    forwardedForHeader(extractClientIp(request.headers))
  );

  if (result.ok) return NextResponse.json({ ok: true });

  if (result.status === 429) {
    return NextResponse.json(
      { ok: false, reason: "rate", message: "Terlalu banyak percobaan. Coba lagi beberapa saat lagi." },
      { status: 429 }
    );
  }

  // 403 tanda tangan salah/kedaluwarsa, 404 akun sudah tidak ada — bagi
  // pengguna keduanya sama: tautan ini tidak bisa dipakai lagi.
  return NextResponse.json({ ok: false, reason: "invalid", message: result.message }, { status: result.status });
}
