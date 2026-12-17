import { NextResponse } from "next/server";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { extractClientIp, forwardedForHeader } from "@/lib/client-ip";

/**
 * POST /api/events — penerus pencatatan kunjungan/klik profil
 * (Phase 4 Tahap 6; Laravel: `POST /api/entities/{slug}/events`, 204).
 * Body: `{ slug, type, referrer? }`.
 *
 * DUA header diteruskan, dan keduanya wajib:
 * - `X-Forwarded-For` = IP pengunjung (`lib/client-ip.ts`).
 * - `X-Client-User-Agent` = user agent pengunjung. Tanpa ini fetch
 *   server-ke-server membawa UA proses Next, dan semua pengunjung satu
 *   IP punya `visitor_hash` identik — "pengunjung unik" jadi angka
 *   palsu. Dua kali sudah jadi temuan (limiter Phase 3; artikel Tahap 3).
 *
 * Pencatatan adalah efek samping: kegagalannya tidak boleh terlihat
 * pengunjung. Handler ini membalas 204 untuk semua yang sampai ke API
 * (termasuk 404 dan 429) — kecuali 403 CSRF dan 422 bentuk salah.
 * Tidak ada `type` yang divalidasi di sini; daftar tertutupnya hidup di
 * API dan tidak disalin ke web.
 */
export async function POST(request: Request) {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  let body: { slug?: unknown; type?: unknown; referrer?: unknown };
  try {
    body = await request.json();
  } catch {
    return new NextResponse(null, { status: 422 });
  }

  if (typeof body.slug !== "string" || body.slug === "" || typeof body.type !== "string") {
    return new NextResponse(null, { status: 422 });
  }

  const base = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!base) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set — lihat web/.env.example.");
  }

  const userAgent = request.headers.get("user-agent");

  try {
    await fetch(`${base}/api/entities/${encodeURIComponent(body.slug)}/events`, {
      method: "POST",
      cache: "no-store",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        ...forwardedForHeader(extractClientIp(request.headers)),
        ...(userAgent ? { "X-Client-User-Agent": userAgent } : {}),
      },
      body: JSON.stringify({
        type: body.type,
        referrer: typeof body.referrer === "string" ? body.referrer : null,
      }),
    });
  } catch {
    // API tak terjangkau: pencatatan hilang, pengunjung tidak peduli.
  }

  return new NextResponse(null, { status: 204 });
}
