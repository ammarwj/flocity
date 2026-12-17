import { NextResponse } from "next/server";
import { postPublicApi } from "@/lib/api/public-api";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { extractClientIp, forwardedForHeader } from "@/lib/client-ip";

/**
 * POST /api/public-forms/[slug]/[formSlug] — proksi kiriman formulir
 * warga (Phase 4 Tahap 5; Laravel: `POST /api/entities/{slug}/forms/{formSlug}/submissions`).
 *
 * ANONIM: tidak ada token untuk dicuri, tetapi `isSameOrigin` tetap
 * dipasang seperti handler tulis lain, dan `Origin` yang hilang DITOLAK.
 *
 * IP pengunjung WAJIB diteruskan (`forwardedForHeader`): API menghitung
 * `ip_hash` dan rate limit `forms-submit` dari IP itu. Tanpa header ini
 * semua pengirim berbagi IP proses Next — limiter terasa global dan hash
 * satu nilai untuk semua orang (temuan Phase 3 no. 2 dan 9).
 *
 * Balasan ke klien sengaja tidak membedakan "entitas tidak ada",
 * "formulir tidak ada", dan "formulir tidak lagi menerima kiriman" —
 * ketiganya 404 dengan kalimat yang sama, supaya halaman ini tidak jadi
 * alat menebak entitas yang belum terbit.
 */
export async function POST(
  request: Request,
  props: { params: Promise<{ slug: string; formSlug: string }> }
) {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const { slug, formSlug } = await props.params;

  let body: unknown;
  try {
    body = await request.json();
  } catch {
    return NextResponse.json(
      { ok: false, message: "Isi formulir tidak valid." },
      { status: 422 }
    );
  }

  const result = await postPublicApi<{ message: string }>(
    `/api/entities/${encodeURIComponent(slug)}/forms/${encodeURIComponent(formSlug)}/submissions`,
    body,
    forwardedForHeader(extractClientIp(request.headers))
  );

  if (!result.ok) {
    if (result.status === 429) {
      return NextResponse.json(
        {
          ok: false,
          message:
            "Terlalu banyak kiriman dari jaringan Anda. Tunggu beberapa menit, lalu kirim lagi.",
        },
        { status: 429 }
      );
    }
    if (result.status === 404) {
      return NextResponse.json(
        { ok: false, message: "Formulir ini sudah tidak menerima kiriman." },
        { status: 404 }
      );
    }
    return NextResponse.json(
      { ok: false, message: result.message, errors: result.errors },
      { status: result.status }
    );
  }

  return NextResponse.json({ ok: true, message: result.data.message }, { status: 201 });
}
