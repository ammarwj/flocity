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

export async function postAuthApi<T>(path: string, body: unknown): Promise<AuthApiResult<T>> {
  const res = await fetch(`${getApiBaseUrl()}${path}`, {
    method: "POST",
    cache: "no-store",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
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
