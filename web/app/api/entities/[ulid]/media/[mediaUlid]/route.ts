import { NextResponse } from "next/server";
import { readAccessToken } from "@/lib/auth/session";
import { isSameOrigin } from "@/lib/auth/same-origin";
import type { MediaItem } from "@/lib/api/types";

/**
 * Proxy `PUT /api/entities/{ulid}/media/{mediaUlid}` (Phase 4 Tahap 4,
 * galeri lanjutan) — ubah KETERANGAN (`caption`) satu foto. Tidak
 * mengganti berkas (upload baru) atau urutan (`media/reorder/route.ts`
 * di sebelah). Pola persis `app/api/entities/[ulid]/catalog/[itemUlid]/
 * route.ts`.
 *
 * `DELETE /api/entities/{ulid}/media/{mediaUlid}` TETAP di
 * `app/api/entities/[ulid]/media/route.ts` (body `{mediaUlid}`, pola
 * Phase 1 lama) — tidak dipindah ke sini supaya `GalleryManager` yang
 * sudah memanggilnya tidak perlu diubah di luar penambahan fitur Tahap 4.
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
  props: { params: Promise<{ ulid: string; mediaUlid: string }> }
) {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const { ulid, mediaUlid } = await props.params;
  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ ok: false, message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  const body = await request.json();

  const res = await fetch(`${getApiBaseUrl()}/api/entities/${ulid}/media/${mediaUlid}`, {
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
        message: (payload.message as string) ?? "Gagal menyimpan keterangan.",
        errors: payload.errors,
      },
      { status: res.status }
    );
  }

  return NextResponse.json({ ok: true, data: (payload.data ?? payload) as MediaItem });
}
