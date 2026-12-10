import "server-only";

/**
 * Klien API tipis untuk endpoint PUBLIK Laravel yang menerima tulisan
 * TANPA token (anonim) — bedanya dari `lib/api/client.ts` (`apiGet`,
 * murni GET) dan dari `lib/auth/auth-api.ts` (khusus
 * register/login/forgot/reset, docblock-nya sendiri membatasi begitu).
 * Dipakai Route Handler yang menjembatani form anonim ke API, mis.
 * laporan warga (docs/phase3-progress.md Tahap 6,
 * `app/api/public-services/[slug]/reports/route.ts`) — dan endpoint
 * publik tulis berikutnya yang serupa, supaya tidak menulis ulang
 * bentuk error yang sama tiap kali.
 *
 * Selalu meneruskan status HTTP asli (termasuk 429 rate limit dengan
 * header `Retry-After`) ke Route Handler pemanggil, bukan membungkusnya
 * jadi exception — pemanggil yang memutuskan bagaimana menjelaskannya
 * ke manusia (CLAUDE.md "429 adalah keadaan normal").
 */

export type PublicApiResult<T> =
  | { ok: true; status: number; data: T }
  | {
      ok: false;
      status: number;
      message: string;
      errors?: Record<string, string[]>;
      retryAfter?: string | null;
    };

function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set — lihat web/.env.example.");
  }
  return baseUrl;
}

export async function postPublicApi<T>(
  path: string,
  body: unknown,
  extraHeaders: Record<string, string> = {}
): Promise<PublicApiResult<T>> {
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
