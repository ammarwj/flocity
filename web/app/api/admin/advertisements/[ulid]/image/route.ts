import { NextResponse } from "next/server";
import { readAccessToken } from "@/lib/auth/session";
import { isSameOrigin } from "@/lib/auth/same-origin";
import type { AdminAdvertisement } from "@/lib/api/admin-types";

/**
 * Proxy unggah multipart `POST /api/admin/advertisements/{ulid}/image`
 * (Phase 4 Tahap 7) — banner iklan. Bukan Server Action: Server Action
 * dibatasi 1MB per badan secara bawaan, banner boleh sampai 10MB.
 *
 * Pola persis `app/api/entities/[ulid]/articles/[articleUlid]/image/route.ts`:
 * `isSameOrigin` PERTAMA (CSRF — cookie sesi `SameSite=Lax` saja tidak
 * cukup, lihat `lib/auth/same-origin.ts`), lalu token dari cookie httpOnly,
 * lalu `FormData` diteruskan apa adanya. Batas 10MB, tipe nyata (magic
 * byte), penolakan SVG, dan konversi WebP ditegakkan SERVER Laravel;
 * proxy ini tidak menduplikasi gerbangnya. Gerbang izin (`ads.manage`)
 * juga di API — 403 diteruskan apa adanya.
 *
 * Mengganti banner iklan `active` mengembalikannya ke `draft` (API);
 * antarmuka mengatakannya SEBELUM admin memilih berkas.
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

  let formData: FormData;
  try {
    formData = await request.formData();
  } catch {
    return NextResponse.json({ ok: false, message: "Isi permintaan tidak valid." }, { status: 422 });
  }

  const res = await fetch(`${getApiBaseUrl()}/api/admin/advertisements/${encodeURIComponent(ulid)}/image`, {
    method: "POST",
    cache: "no-store",
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
    body: formData,
  });

  let payload: Record<string, unknown> = {};
  try {
    payload = await res.json();
  } catch {
    // Badan bukan JSON (mis. 413 dari nginx).
  }

  if (!res.ok) {
    return NextResponse.json(
      {
        ok: false,
        message:
          (payload.message as string) ??
          (res.status === 413 ? "Ukuran berkas maksimal 10MB." : "Gagal mengunggah banner."),
        errors: payload.errors,
      },
      { status: res.status }
    );
  }

  return NextResponse.json({ ok: true, data: (payload.data ?? payload) as AdminAdvertisement });
}
