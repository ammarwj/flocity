/**
 * Fetch wrapper tipis untuk API Laravel. Base URL selalu dari env
 * (`NEXT_PUBLIC_API_BASE_URL`, CLAUDE.md "Alamat & lingkungan") — tidak
 * pernah hardcode `localhost` atau domain produksi di sini.
 *
 * Tidak membungkus bentuk response (lib/api/* mengembalikan `{ data }` /
 * `{ data, meta }` apa adanya, cerminan docs/api-contract.md §2) — hanya
 * menyatukan error handling supaya tiap pemanggil tidak menulis ulang
 * `res.ok` check.
 */

export class ApiError extends Error {
  readonly status: number;
  readonly errors: Record<string, string[]> | undefined;
  /**
   * Hadir HANYA pada 403 batas paket (`FeatureLimitException::toArray()`,
   * docs/api-contract.md §4, docs/phase2-progress.md §0.4) — 403 izin/role
   * polos tidak pernah menyertakan ini. Frontend membedakan dua 403 itu
   * dari ada-tidaknya field ini, BUKAN dari angka status: "Anda tidak
   * berhak" tidak dapat tombol apa pun, "paket Anda belum mencakup ini"
   * dapat tombol "Lihat paket" ke `/paket`.
   */
  readonly feature: string | undefined;
  readonly limit: number | undefined;
  /** Penanda mesin dari API, mis. `email_verification_required`. */
  readonly code: string | undefined;

  constructor(
    status: number,
    message: string,
    errors?: Record<string, string[]>,
    feature?: string,
    limit?: number,
    code?: string
  ) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.errors = errors;
    this.feature = feature;
    this.limit = limit;
    this.code = code;
  }
}

/** `true` kalau error ini 403 batas PAKET (ada `feature`), bukan izin/role. */
export function isFeatureLimit(error: unknown): error is ApiError & { feature: string } {
  return error instanceof ApiError && error.status === 403 && error.feature !== undefined;
}

function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    // Gagal keras di build/runtime lebih baik daripada diam-diam memanggil
    // "" dan mendarat ke origin web sendiri.
    throw new Error(
      "NEXT_PUBLIC_API_BASE_URL belum di-set: lihat web/.env.example."
    );
  }
  return baseUrl;
}

/**
 * GET ke API publik Flocity. Tidak pernah mengirim header Authorization —
 * seluruh endpoint yang dipanggil dari `lib/api/*` untuk halaman publik
 * adalah rute **P** di docs/api-contract.md §6.
 */
export async function apiGet<T>(path: string, init?: RequestInit): Promise<T> {
  const url = `${getApiBaseUrl()}${path}`;
  const res = await fetch(url, {
    ...init,
    method: "GET",
    headers: {
      Accept: "application/json",
      ...init?.headers,
    },
  });

  if (!res.ok) {
    let message = `Permintaan ke API gagal (${res.status}).`;
    let errors: Record<string, string[]> | undefined;
    let feature: string | undefined;
    let limit: number | undefined;
    try {
      const body = (await res.json()) as {
        message?: string;
        errors?: Record<string, string[]>;
        feature?: string;
        limit?: number;
      };
      if (body?.message) message = body.message;
      errors = body?.errors;
      feature = body?.feature;
      limit = body?.limit;
    } catch {
      // Badan error bukan JSON — pakai message generik di atas.
    }
    throw new ApiError(res.status, message, errors, feature, limit);
  }

  return (await res.json()) as T;
}

/** true kalau error-nya "tidak ketemu/tidak berhak di konteks publik" (404). */
export function isNotFound(error: unknown): boolean {
  return error instanceof ApiError && error.status === 404;
}
