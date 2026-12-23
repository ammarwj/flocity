import { NextResponse } from "next/server";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN } from "@/lib/api/authed-proxy";
import { readAccessToken } from "@/lib/auth/session";

/**
 * POST → `GET /api/entities/{ulid}/forms/{formUlid}/submissions/export` di
 * Laravel, yang membalas CSV kiriman formulir (data pribadi warga).
 *
 * POST, bukan GET, walau API-nya GET: ekspor punya efek samping (audit
 * log beraktor + jumlah baris) dan mengeluarkan data pribadi dalam jumlah
 * besar. Sebagai GET, tautan di situs lain bisa memicunya atas nama owner
 * yang sedang login (`SameSite=Lax` tetap mengirim cookie pada navigasi
 * GET). Sebagai POST ia lewat `isSameOrigin` seperti setiap handler tulis,
 * dan `tests/api/same-origin.test.ts` menjaganya dari disk.
 *
 * Gerbangnya tetap di API (owner saja, `FormSubmissionPolicy::export`).
 * Sukses: body CSV diteruskan apa adanya, tidak pernah `res.json()`.
 * Gagal (422 batas baris, 403, 429): JSON `{ ok, message, errors }`.
 */
function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set: lihat web/.env.example.");
  }
  return baseUrl;
}

const DATE = /^\d{4}-\d{2}-\d{2}$/;

export async function POST(
  request: Request,
  props: { params: Promise<{ ulid: string; formUlid: string }> }
) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ ok: false, message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  let body: { from?: unknown; to?: unknown } = {};
  try {
    body = await request.json();
  } catch {
    return NextResponse.json({ ok: false, message: "Isi permintaan tidak valid." }, { status: 422 });
  }

  // Hanya bentuk tanggal yang diteruskan; validasi isinya milik API.
  const query = new URLSearchParams();
  if (typeof body.from === "string" && DATE.test(body.from)) query.set("from", body.from);
  if (typeof body.to === "string" && DATE.test(body.to)) query.set("to", body.to);

  const { ulid, formUlid } = await props.params;
  const qs = query.toString();
  const res = await fetch(
    `${getApiBaseUrl()}/api/entities/${ulid}/forms/${formUlid}/submissions/export${qs ? `?${qs}` : ""}`,
    {
      headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
      cache: "no-store",
    }
  );

  if (!res.ok) {
    let payload: Record<string, unknown> = {};
    try {
      payload = await res.json();
    } catch {
      // badan bukan JSON
    }
    const fallback =
      res.status === 429
        ? "Terlalu sering mengekspor. Coba lagi dalam beberapa menit."
        : "Gagal mengekspor kiriman.";
    return NextResponse.json(
      { ok: false, message: (payload.message as string) ?? fallback, errors: payload.errors },
      { status: res.status }
    );
  }

  return new NextResponse(res.body, {
    status: 200,
    headers: {
      "Content-Type": res.headers.get("Content-Type") ?? "text/csv; charset=UTF-8",
      "Content-Disposition": res.headers.get("Content-Disposition") ?? "attachment",
      "Cache-Control": "no-store",
    },
  });
}
