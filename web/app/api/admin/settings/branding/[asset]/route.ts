import { NextResponse } from "next/server";
import { revalidateTag } from "next/cache";
import { readAccessToken } from "@/lib/auth/session";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { SITE_BRANDING_TAG } from "@/lib/api/site-branding";
import type { SiteBranding } from "@/lib/api/types";

/**
 * Proxy `POST`/`DELETE /api/admin/settings/branding/{logo|favicon}`: logo
 * dan favicon situs. Bukan Server Action: Server Action dibatasi 1MB per
 * badan secara bawaan, gambar boleh sampai 10MB.
 *
 * Pola `app/api/admin/advertisements/[ulid]/image/route.ts`: `isSameOrigin`
 * PERTAMA (CSRF), lalu token dari cookie httpOnly, lalu badan diteruskan
 * apa adanya. Batas 10MB, tipe nyata, penolakan SVG, favicon persegi,
 * konversi WebP, dan gerbang super admin semuanya ditegakkan API.
 *
 * Sesudah berhasil, cache `site-branding` dikedaluwarsakan SEKETIKA
 * (`expire: 0`), supaya halaman berikutnya yang dibuka super admin sudah
 * memakai logo baru. `updateTag` tidak tersedia di Route Handler.
 */
const ASSETS = new Set(["logo", "favicon"]);

function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set: lihat web/.env.example.");
  }
  return baseUrl;
}

type Params = { params: Promise<{ asset: string }> };

async function forward(request: Request, props: Params, method: "POST" | "DELETE") {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const { asset } = await props.params;
  if (!ASSETS.has(asset)) {
    return NextResponse.json({ ok: false, message: "Tidak ditemukan." }, { status: 404 });
  }

  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ ok: false, message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  let body: FormData | undefined;
  if (method === "POST") {
    try {
      body = await request.formData();
    } catch {
      return NextResponse.json({ ok: false, message: "Isi permintaan tidak valid." }, { status: 422 });
    }
  }

  const res = await fetch(`${getApiBaseUrl()}/api/admin/settings/branding/${asset}`, {
    method,
    cache: "no-store",
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
    body,
  });

  let payload: Record<string, unknown> = {};
  try {
    payload = await res.json();
  } catch {
    // Badan bukan JSON (mis. 413 dari nginx).
  }

  if (!res.ok) {
    const errors = payload.errors as Record<string, string[]> | undefined;
    return NextResponse.json(
      {
        ok: false,
        message:
          errors?.file?.[0] ??
          (payload.message as string | undefined) ??
          (res.status === 413 ? "Ukuran berkas maksimal 10MB." : "Gagal menyimpan gambar."),
      },
      { status: res.status }
    );
  }

  revalidateTag(SITE_BRANDING_TAG, { expire: 0 });

  return NextResponse.json({ ok: true, data: payload.data as SiteBranding });
}

export async function POST(request: Request, props: Params) {
  return forward(request, props, "POST");
}

export async function DELETE(request: Request, props: Params) {
  return forward(request, props, "DELETE");
}
