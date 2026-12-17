import { NextResponse } from "next/server";
import { readAccessToken } from "@/lib/auth/session";
import { isSameOrigin } from "@/lib/auth/same-origin";
import type { Article } from "@/lib/api/types";

/**
 * Proxy `PUT`/`DELETE /api/entities/{ulid}/articles/{articleUlid}`
 * (Phase 4 Tahap 3). Pola persis
 * `app/api/entities/[ulid]/catalog/[itemUlid]/route.ts` — lihat
 * docblock di `app/api/entities/[ulid]/articles/route.ts` untuk alasan
 * Route Handler vs Server Action. `PUT` di sini TIDAK BISA menulis
 * `status`/`published_at`/`slug` walau klien mengirimnya menumpang —
 * `EntityArticle::$fillable` tidak menyertakannya (§0.4), jadi payload
 * apa pun di luar `title`/`excerpt`/`body` diabaikan API, bukan ditolak
 * di sini.
 */
function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set — lihat web/.env.example.");
  }
  return baseUrl;
}

export async function PUT(
  request: Request,
  props: { params: Promise<{ ulid: string; articleUlid: string }> }
) {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const { ulid, articleUlid } = await props.params;
  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ ok: false, message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  const body = await request.json();

  const res = await fetch(`${getApiBaseUrl()}/api/entities/${ulid}/articles/${articleUlid}`, {
    method: "PUT",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify(body),
  });

  let payload: Record<string, unknown> = {};
  try {
    payload = await res.json();
  } catch {
    // Badan bukan JSON.
  }

  if (!res.ok) {
    return NextResponse.json(
      {
        ok: false,
        message: (payload.message as string) ?? "Gagal memperbarui artikel.",
        errors: payload.errors,
        feature: payload.feature,
        limit: payload.limit,
      },
      { status: res.status }
    );
  }

  return NextResponse.json({ ok: true, data: (payload.data ?? payload) as Article });
}

export async function DELETE(
  request: Request,
  props: { params: Promise<{ ulid: string; articleUlid: string }> }
) {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const { ulid, articleUlid } = await props.params;
  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ ok: false, message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  const res = await fetch(`${getApiBaseUrl()}/api/entities/${ulid}/articles/${articleUlid}`, {
    method: "DELETE",
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
  });

  if (!res.ok) {
    let message = "Gagal menghapus artikel.";
    try {
      const payload = await res.json();
      if (payload?.message) message = payload.message;
    } catch {
      // noop
    }
    return NextResponse.json({ ok: false, message }, { status: res.status });
  }

  return NextResponse.json({ ok: true });
}
