import { NextResponse } from "next/server";
import { readAccessToken } from "@/lib/auth/session";
import type { CatalogItem } from "@/lib/api/types";
import { isSameOrigin } from "@/lib/auth/same-origin";

/**
 * Proxy upload multipart `POST /api/entities/{ulid}/catalog/{itemUlid}/image`
 * (Phase 4 Tahap 2). TIDAK bisa lewat `apiFetchAuthed` (hanya JSON) — pola
 * persis `app/api/entities/[ulid]/media/route.ts`: baca cookie httpOnly
 * sendiri, teruskan `FormData` apa adanya. Batas 10MB & validasi tipe
 * nyata (magic byte) ditegakkan SERVER Laravel; proxy ini tidak
 * menduplikasi gerbangnya.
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
  props: { params: Promise<{ ulid: string; itemUlid: string }> }
) {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const { ulid, itemUlid } = await props.params;
  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ ok: false, message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  const formData = await request.formData();

  const res = await fetch(`${getApiBaseUrl()}/api/entities/${ulid}/catalog/${itemUlid}/image`, {
    method: "POST",
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
    },
    body: formData,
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
        message: (payload.message as string) ?? "Gagal mengunggah gambar.",
        errors: payload.errors,
      },
      { status: res.status }
    );
  }

  return NextResponse.json({ ok: true, data: (payload.data ?? payload) as CatalogItem });
}
