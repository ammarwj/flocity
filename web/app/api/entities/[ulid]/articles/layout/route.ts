import { NextResponse } from "next/server";
import { readAccessToken } from "@/lib/auth/session";
import { isSameOrigin } from "@/lib/auth/same-origin";

/**
 * Proxy `PUT /api/entities/{ulid}/articles/layout`: bentuk artikel di profil
 * publik (`list` atau `grid`). Nilainya divalidasi API, bukan di sini.
 */
function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set: lihat web/.env.example.");
  }
  return baseUrl;
}

export async function PUT(request: Request, props: { params: Promise<{ ulid: string }> }) {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const { ulid } = await props.params;
  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ ok: false, message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  const body = await request.json();

  const res = await fetch(`${getApiBaseUrl()}/api/entities/${ulid}/articles/layout`, {
    method: "PUT",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify(body),
  });

  if (!res.ok) {
    let message = "Gagal menyimpan tampilan.";
    let errors: Record<string, string[]> | undefined;
    try {
      const payload = await res.json();
      if (payload?.message) message = payload.message;
      errors = payload?.errors;
    } catch {
      // noop
    }
    return NextResponse.json({ ok: false, message, errors }, { status: res.status });
  }

  return NextResponse.json({ ok: true });
}
