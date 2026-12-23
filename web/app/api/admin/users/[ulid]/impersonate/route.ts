import { NextResponse } from "next/server";
import type { AuthTokenResponse } from "@/lib/api/types";
import { isSameOrigin } from "@/lib/auth/same-origin";
import {
  readAccessToken,
  readStashedAdminToken,
  stashAdminSession,
  writeSession,
} from "@/lib/auth/session";

/**
 * POST /api/admin/users/{ulid}/impersonate (Route Handler Next.js). Tombol
 * "Masuk sebagai" di /admin/pengguna.
 *
 * Gate sesungguhnya di API (`UserPolicy::impersonate`). Di sini hanya
 * pertukaran cookie: token admin dipindah ke simpanan, token penyamaran
 * masuk ke `fc_at`. Lihat blok "Masuk sebagai" di `lib/auth/session.ts`.
 *
 * `fetch` langsung, bukan `apiFetchAuthed`: yang itu menjawab 401 dengan
 * `redirect()`, dan pemanggil handler ini adalah `fetch` di dialog yang
 * butuh JSON untuk menampilkan pesannya.
 */
function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set: lihat web/.env.example.");
  }
  return baseUrl;
}

export async function POST(request: Request, props: { params: Promise<{ ulid: string }> }) {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ ok: false, message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  // Simpanan yang masih ada berarti sesi ini sudah penyamaran. API juga akan
  // menolaknya (akun biasa tidak lolos `platform.staff`), tetapi menimpa
  // simpanan di sini akan menghilangkan token admin yang asli.
  if (await readStashedAdminToken()) {
    return NextResponse.json(
      { ok: false, message: "Anda sedang masuk sebagai pengguna lain. Kembali ke akun admin lebih dulu." },
      { status: 409 }
    );
  }

  const { ulid } = await props.params;

  const res = await fetch(`${getApiBaseUrl()}/api/admin/users/${encodeURIComponent(ulid)}/impersonate`, {
    method: "POST",
    cache: "no-store",
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
  });

  let payload: Partial<AuthTokenResponse> & { message?: string } = {};
  try {
    payload = await res.json();
  } catch {
    // Badan bukan JSON: pesan generik di bawah.
  }

  if (!res.ok || !payload.access_token || !payload.expires_in) {
    return NextResponse.json(
      { ok: false, message: payload.message ?? "Belum berhasil masuk. Coba lagi." },
      { status: res.ok ? 502 : res.status }
    );
  }

  if (!(await stashAdminSession())) {
    return NextResponse.json(
      { ok: false, message: "Sesi Anda sudah berakhir. Masuk lagi, lalu ulangi." },
      { status: 401 }
    );
  }

  await writeSession({ accessToken: payload.access_token, expiresIn: payload.expires_in });

  return NextResponse.json({ ok: true, redirectTo: "/dashboard" });
}
