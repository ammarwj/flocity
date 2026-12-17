import { NextResponse } from "next/server";
import { readAccessToken } from "@/lib/auth/session";
import { isSameOrigin } from "@/lib/auth/same-origin";
import type { Article } from "@/lib/api/types";

/**
 * Proxy `POST /api/entities/{ulid}/articles/{articleUlid}/publish`
 * (Phase 4 Tahap 3). Gate `entity.articles.publish` — SENGAJA terpisah
 * dari `entity.articles.manage` (§0.4) — ditegakkan API lewat
 * `EntityArticlePolicy::publish()`, bukan di sini. 403 polos (tanpa
 * `feature`) berarti anggota ini punya `manage` tapi tidak punya
 * `publish`.
 */
function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set — lihat web/.env.example.");
  }
  return baseUrl;
}

export async function POST(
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

  const res = await fetch(`${getApiBaseUrl()}/api/entities/${ulid}/articles/${articleUlid}/publish`, {
    method: "POST",
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
  });

  let payload: Record<string, unknown> = {};
  try {
    payload = await res.json();
  } catch {
    // Badan bukan JSON.
  }

  if (!res.ok) {
    return NextResponse.json(
      { ok: false, message: (payload.message as string) ?? "Gagal menerbitkan artikel." },
      { status: res.status }
    );
  }

  return NextResponse.json({ ok: true, data: (payload.data ?? payload) as Article });
}
