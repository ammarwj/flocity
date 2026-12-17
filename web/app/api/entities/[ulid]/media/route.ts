import { NextResponse } from "next/server";
import { readAccessToken } from "@/lib/auth/session";
import type { MediaItem } from "@/lib/api/types";
import { isSameOrigin } from "@/lib/auth/same-origin";

/**
 * Proxy upload multipart — TIDAK bisa lewat `apiFetchAuthed`
 * (lib/api/authed-client.ts, lihat docblock di sana: "tidak bisa untuk
 * endpoint biner/multipart"). Route Handler ini membaca cookie httpOnly
 * sendiri lewat `readAccessToken()`, meneruskan `FormData` apa adanya ke
 * `POST /api/entities/{ulid}/media` (batas 10MB & validasi tipe nyata
 * ditegakkan SERVER Laravel, CLAUDE.md "Upload & storage" — proxy ini
 * tidak menduplikasi gerbangnya).
 */
function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set — lihat web/.env.example.");
  }
  return baseUrl;
}

export async function POST(request: Request, props: { params: Promise<{ ulid: string }> }) {
  // Lapis kedua di belakang SameSite=Lax (lihat lib/auth/same-origin.ts).
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const { ulid } = await props.params;
  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ ok: false, message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  const formData = await request.formData();

  const res = await fetch(`${getApiBaseUrl()}/api/entities/${ulid}/media`, {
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
    // `feature`/`limit` hadir HANYA pada 403 batas paket
    // (`FeatureLimitException::toArray()`, docs/api-contract.md §4) —
    // diteruskan apa adanya supaya `GalleryManager` bisa membedakannya
    // dari 403 izin/role polos (CLAUDE.md "klien tidak menyusun ulang
    // aturan server": pembeda datang dari server, tidak ditebak di sini).
    return NextResponse.json(
      {
        ok: false,
        message: (payload.message as string) ?? "Gagal mengunggah berkas.",
        errors: payload.errors,
        feature: payload.feature,
        limit: payload.limit,
      },
      { status: res.status }
    );
  }

  return NextResponse.json({ ok: true, data: (payload.data ?? payload) as MediaItem });
}

export async function DELETE(request: Request, props: { params: Promise<{ ulid: string }> }) {
  // Lapis kedua di belakang SameSite=Lax (lihat lib/auth/same-origin.ts).
  //
  // BUG ditemukan Tahap 4b (2026-12-11, cakupan #1 "isSameOrigin di
  // ketujuh — sekarang 17 — Route Handler tulis"): `POST` di berkas ini
  // SUDAH memanggilnya sejak Phase 1, `DELETE` di bawahnya TIDAK PERNAH
  // — persis kelas kesalahan yang Tahap 4b ada untuk menutup ("handler
  // kedelapan yang lupa memanggilnya mendarat hijau"). Sabotase
  // menghapus baris ini HARUS memerahkan HANYA test "media DELETE" di
  // `tests/api/same-origin.test.ts`, bukan test lain.
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const { ulid } = await props.params;
  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ ok: false, message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  const { mediaUlid } = (await request.json()) as { mediaUlid: string };

  const res = await fetch(`${getApiBaseUrl()}/api/entities/${ulid}/media/${mediaUlid}`, {
    method: "DELETE",
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
  });

  if (!res.ok) {
    let message = "Gagal menghapus foto.";
    try {
      const body = await res.json();
      if (body?.message) message = body.message;
    } catch {
      // noop
    }
    return NextResponse.json({ ok: false, message }, { status: res.status });
  }

  return NextResponse.json({ ok: true });
}
