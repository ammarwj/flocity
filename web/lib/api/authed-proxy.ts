import "server-only";

import { NextResponse } from "next/server";
import { readAccessToken } from "@/lib/auth/session";

/**
 * Penerus Route Handler → API Laravel untuk rute tulis ber-token
 * (Phase 4 Tahap 5). Hanya MENERUSKAN — bukan penjaga CSRF: setiap
 * Route Handler tetap memanggil `isSameOrigin()` sendiri SEBELUM
 * memanggil ini, terlihat di berkasnya, dan test
 * `tests/api/same-origin.test.ts` membuktikan pemasangannya per
 * handler. Menyembunyikan pemeriksaan itu di sini akan membuat
 * sabotase satu handler tidak memerahkan test handler itu.
 *
 * `feature`/`limit` diteruskan apa adanya: hadir HANYA pada 403 batas
 * paket, dan itulah yang membedakannya dari 403 izin polos.
 */
function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set: lihat web/.env.example.");
  }
  return baseUrl;
}

export const FORBIDDEN_ORIGIN = () =>
  NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });

export async function forwardAuthed(
  method: "POST" | "PUT" | "DELETE",
  path: string,
  options: { body?: unknown; failureMessage: string }
): Promise<NextResponse> {
  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json(
      { ok: false, message: "Sesi berakhir. Masuk kembali." },
      { status: 401 }
    );
  }

  // `FormData` diteruskan apa adanya: `fetch` menulis boundary-nya sendiri.
  const { body } = options;
  const json = body !== undefined && !(body instanceof FormData);

  const res = await fetch(`${getApiBaseUrl()}${path}`, {
    method,
    cache: "no-store",
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
      ...(json ? { "Content-Type": "application/json" } : {}),
    },
    ...(body !== undefined ? { body: json ? JSON.stringify(body) : (body as FormData) } : {}),
  });

  let payload: Record<string, unknown> = {};
  try {
    payload = await res.json();
  } catch {
    // 204 atau badan bukan JSON.
  }

  if (!res.ok) {
    return NextResponse.json(
      {
        ok: false,
        message: (payload.message as string) ?? options.failureMessage,
        errors: payload.errors,
        feature: payload.feature,
        limit: payload.limit,
      },
      { status: res.status }
    );
  }

  return NextResponse.json({ ok: true, data: payload.data });
}

/** Baca badan multipart permintaan; badan rusak = 422 yang jelas, bukan 500. */
export async function readFormBody(
  request: Request
): Promise<{ ok: true; body: FormData } | { ok: false; response: NextResponse }> {
  try {
    return { ok: true, body: await request.formData() };
  } catch {
    return {
      ok: false,
      response: NextResponse.json({ ok: false, message: "Isi permintaan tidak valid." }, { status: 422 }),
    };
  }
}

/** Baca badan JSON permintaan; badan rusak = 422 yang jelas, bukan 500. */
export async function readJsonBody(
  request: Request
): Promise<{ ok: true; body: unknown } | { ok: false; response: NextResponse }> {
  try {
    return { ok: true, body: await request.json() };
  } catch {
    return {
      ok: false,
      response: NextResponse.json(
        { ok: false, message: "Isi permintaan tidak valid." },
        { status: 422 }
      ),
    };
  }
}
