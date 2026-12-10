import "server-only";

/**
 * Klien API tipis untuk endpoint auth yang TIDAK butuh token
 * (register/login/forgot/reset) — dipakai hanya oleh Route Handler di
 * `app/api/auth/*`. Sengaja bukan di `lib/api/client.ts`: `apiGet` di
 * sana murni GET untuk rute publik umum (direktori, kategori), sementara
 * ini selalu POST dan selalu meneruskan status HTTP asli (termasuk 429
 * rate limit dengan header `Retry-After`) apa adanya ke Route Handler
 * pemanggil — bentuk error yang berbeda dari konvensi `ApiError` dashboard.
 */

export type AuthApiResult<T> =
  | { ok: true; status: number; data: T }
  | { ok: false; status: number; message: string; errors?: Record<string, string[]>; retryAfter?: string | null };

function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set — lihat web/.env.example.");
  }
  return baseUrl;
}

/**
 * `extraHeaders` — audit `security` Phase 3 (temuan 2): Route Handler
 * pemanggil WAJIB menyelipkan `X-Forwarded-For` di sini lewat
 * `forwardedForHeader(extractClientIp(request.headers))`
 * (`lib/client-ip.ts`), supaya limiter `auth-login`/`auth-password-forgot`/
 * `auth-password-reset` di API (`Limit::by($request->ip())`) melihat IP
 * pengunjung sungguhan, bukan IP proses Next.js — tanpa ini SATU
 * pengunjung memakai limit membuat SEMUA pengunjung lain ikut 429.
 */
export async function postAuthApi<T>(
  path: string,
  body: unknown,
  extraHeaders: Record<string, string> = {}
): Promise<AuthApiResult<T>> {
  const res = await fetch(`${getApiBaseUrl()}${path}`, {
    method: "POST",
    cache: "no-store",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      ...extraHeaders,
    },
    body: JSON.stringify(body),
  });

  let payload: Record<string, unknown> = {};
  try {
    payload = await res.json();
  } catch {
    // Badan bukan JSON — tangani sebagai error generik di bawah.
  }

  if (!res.ok) {
    return {
      ok: false,
      status: res.status,
      message: (payload.message as string) ?? "Permintaan gagal. Coba lagi.",
      errors: payload.errors as Record<string, string[]> | undefined,
      retryAfter: res.headers.get("Retry-After"),
    };
  }

  return { ok: true, status: res.status, data: payload as T };
}
