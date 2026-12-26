import "server-only";

import { redirect } from "next/navigation";
import { ApiError } from "./client";
import { readAccessToken } from "@/lib/auth/session";

/**
 * Klien API untuk rute **A** (butuh auth) di docs/api-contract.md §6.
 * Terpisah dari `lib/api/client.ts` dengan sengaja: yang itu TIDAK PERNAH
 * mengirim `Authorization` dan dipakai halaman publik, yang ini selalu
 * mengirimnya. Satu fungsi yang melayani keduanya pada akhirnya akan
 * mengirim header ke endpoint publik atau lupa mengirimnya ke endpoint
 * privat — dan dua-duanya bug yang tidak terlihat sampai produksi.
 *
 * `import "server-only"` wajib di sini: file ini membaca cookie httpOnly,
 * jadi ia tidak boleh pernah ikut ke bundle browser.
 */

function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set: lihat web/.env.example.");
  }
  return baseUrl;
}

type AuthedRequestInit = Omit<RequestInit, "body"> & { body?: unknown };

/**
 * Memanggil API dengan bearer token dari cookie.
 *
 * Tanpa sesi → `redirect('/masuk')` langsung, tidak menembak API tanpa
 * token lalu menerjemahkan 401-nya. 401 dari API (token kedaluwarsa atau
 * dicabut) juga berakhir di `/masuk`, bukan di layar error — lewat
 * `/api/auth/session-expired` yang menghapus cookie-nya lebih dulu.
 *
 * `cache: "no-store"`: data dashboard milik satu orang dan berubah tiap
 * aksi. Response milik akun A yang ter-cache lalu disajikan ke akun B
 * adalah kebocoran, bukan sekadar data basi.
 */
export async function apiFetchAuthed<T>(
  path: string,
  init: AuthedRequestInit = {}
): Promise<T> {
  const token = await readAccessToken();
  if (!token) redirect("/masuk");

  const { body, headers, ...rest } = init;

  const res = await fetch(`${getApiBaseUrl()}${path}`, {
    ...rest,
    cache: "no-store",
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
      ...(body !== undefined ? { "Content-Type": "application/json" } : {}),
      ...headers,
    },
    ...(body !== undefined ? { body: JSON.stringify(body) } : {}),
  });

  // BUKAN langsung ke `/masuk`: cookie token yang ditolak masih hidup, dan
  // `proxy.ts` akan memantulkan `/masuk` kembali ke `/dashboard` — loop.
  // Route ini menghapus cookie (hanya kalau API memang menolaknya) lalu
  // meneruskan ke `/masuk`. Lihat app/api/auth/session-expired/route.ts.
  if (res.status === 401) redirect("/api/auth/session-expired");

  // Akun hasil undangan yang masih memakai kata sandi awal: API menolak
  // semua rute ber-login kecuali "buat kata sandi" (`EnsurePasswordChanged`).
  // Satu tempat untuk seluruh halaman, bukan pemeriksaan per halaman.
  if (res.status === 403) {
    const locked = await res
      .clone()
      .json()
      .then((body: { code?: string }) => body.code === "password_change_required")
      .catch(() => false);
    if (locked) redirect("/sandi-baru");
  }

  if (!res.ok) {
    let message = `Permintaan ke API gagal (${res.status}).`;
    let errors: Record<string, string[]> | undefined;
    let feature: string | undefined;
    let limit: number | undefined;
    let code: string | undefined;
    try {
      const parsed = (await res.json()) as {
        message?: string;
        errors?: Record<string, string[]>;
        feature?: string;
        limit?: number;
        code?: string;
      };
      if (parsed?.message) message = parsed.message;
      errors = parsed?.errors;
      feature = parsed?.feature;
      limit = parsed?.limit;
      code = parsed?.code;
    } catch {
      // Badan bukan JSON — pakai message generik di atas.
    }
    throw new ApiError(res.status, message, errors, feature, limit, code);
  }

  if (res.status === 204) return undefined as T;

  return (await res.json()) as T;
}
