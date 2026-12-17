import { beforeEach, vi } from "vitest";

/**
 * Setup bersama seluruh test `web/` (Tahap 4b). Dua masalah yang sama
 * untuk HAMPIR SEMUA Route Handler tulis, diselesaikan SEKALI di sini
 * daripada ditambal per file test:
 *
 * 1. `next/headers` → `cookies()` memakai `AsyncLocalStorage` yang hanya
 *    terisi saat Next.js SENDIRI memanggil Route Handler lewat
 *    request-nya. Memanggil fungsi `POST`/`PUT`/`DELETE` langsung dari
 *    test (bukan lewat server Next yang jalan) melempar "`cookies` was
 *    called outside a request scope". Di-mock di sini supaya
 *    `readAccessToken()` konsisten membalas `null` (= "tidak ada sesi")
 *    — pilihan ini cukup untuk Tahap 4b karena cakupannya CSRF
 *    (`isSameOrigin`), bukan isi respons sesudahnya: begitu origin lolos,
 *    handler yang butuh token berhenti di 401 generik, status yang jelas
 *    BUKAN 403 CSRF — itu yang dibuktikan test "origin benar lolos".
 * 2. `next/navigation` → `redirect()` melempar exception bertanda
 *    `NEXT_REDIRECT` yang Next.js tangkap di layer routing-nya sendiri.
 *    Di luar itu (di sini), exception itu akan lolos sebagai error test
 *    kalau tidak ditiru bentuknya persis (`digest` diperiksa kode yang
 *    menangkapnya, mis. `logout/route.ts`).
 */
/**
 * `server-only` melempar DI LUAR build Next.js (ia hanya "diizinkan" oleh
 * loader webpack Next, bukan oleh Node/Vite biasa) — lihat
 * `node_modules/server-only/index.js`. Setiap Route Handler yang diuji
 * di sini mengimpornya transitif lewat `lib/auth/session.ts` dkk, jadi
 * di-mock jadi modul kosong supaya test berjalan di Vitest/Node murni
 * TANPA melemahkan maksudnya di kode sungguhan (build Next.js tetap
 * memakai versi asli paket ini, tidak tersentuh mock test).
 */
vi.mock("server-only", () => ({}));

vi.mock("next/headers", () => ({
  cookies: async () => ({
    get: () => undefined,
    set: () => {},
    delete: () => {},
  }),
  headers: async () => new Headers(),
}));

vi.mock("next/navigation", () => ({
  redirect: (url: string) => {
    const error = new Error(`NEXT_REDIRECT:${url}`);
    (error as unknown as { digest: string }).digest = "NEXT_REDIRECT";
    throw error;
  },
}));

// Base URL — dipakai `isSameOrigin` (lib/auth/same-origin.ts) dan setiap
// proxy fetch ke API Laravel. Nilai tetap, bukan dibaca dari .env, supaya
// test tidak bergantung pada berkas yang mungkin tidak ada di CI.
process.env.NEXT_PUBLIC_WEB_BASE_URL = "https://flocity.id";
process.env.NEXT_PUBLIC_API_BASE_URL = "https://api.flocity.id";

/**
 * Stub `fetch` global — SATU-SATUNYA titik yang menembak jaringan
 * sungguhan di route handler manapun (ke `api.flocity.id`). Test "origin
 * benar lolos sampai titik yang masuk akal" tidak pernah bermaksud
 * sungguhan memanggil API; default 401 di sini membedakan dirinya dari
 * 403 CSRF tanpa pernah membuka koneksi nyata. Test yang butuh balasan
 * upstream berbeda meng-override ini sendiri per kasus.
 */
beforeEach(() => {
  vi.stubGlobal(
    "fetch",
    vi.fn(
      async () =>
        new Response(JSON.stringify({ message: "stub upstream" }), {
          status: 401,
          headers: { "Content-Type": "application/json" },
        })
    )
  );
});
