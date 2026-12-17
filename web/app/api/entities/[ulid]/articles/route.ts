import { NextResponse } from "next/server";
import { readAccessToken } from "@/lib/auth/session";
import { isSameOrigin } from "@/lib/auth/same-origin";
import type { Article } from "@/lib/api/types";

/**
 * Proxy `POST /api/entities/{ulid}/articles` (Phase 4 Tahap 3,
 * docs/phase4-progress.md). Route Handler, bukan Server Action — pola
 * sama dengan `app/api/entities/[ulid]/catalog/route.ts`: `ArticleManager`
 * adalah client component yang memanggil lewat `fetch` biasa supaya bisa
 * memperbarui state lokal tanpa `revalidatePath`/reload penuh.
 *
 * `isSameOrigin` WAJIB — endpoint ini menulis baris baru (CLAUDE.md
 * "setiap Route Handler tulis baru").
 */
function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set — lihat web/.env.example.");
  }
  return baseUrl;
}

export async function POST(request: Request, props: { params: Promise<{ ulid: string }> }) {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const { ulid } = await props.params;
  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ ok: false, message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  const body = await request.json();

  const res = await fetch(`${getApiBaseUrl()}/api/entities/${ulid}/articles`, {
    method: "POST",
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
    // `feature`/`limit` hadir HANYA pada 403 batas paket
    // (`FeatureLimitException::toArray()`) — diteruskan apa adanya
    // supaya `ArticleManager` membedakannya dari 403 izin polos
    // (CLAUDE.md "klien tidak menyusun ulang aturan server").
    return NextResponse.json(
      {
        ok: false,
        message: (payload.message as string) ?? "Gagal menambah artikel.",
        errors: payload.errors,
        feature: payload.feature,
        limit: payload.limit,
      },
      { status: res.status }
    );
  }

  return NextResponse.json({ ok: true, data: (payload.data ?? payload) as Article });
}
