import { describe, expect, test } from "vitest";

import { CSRF_CASES, type Case } from "./csrf-cases";

/**
 * Cakupan minimal #1 Tahap 4b (docs/phase4-progress.md "Tahap 4b"):
 * `isSameOrigin` di SETIAP Route Handler tulis (`export POST/PUT/PATCH/
 * DELETE` di `app/api/**`), dihitung dari disk 2026-12-11 lewat
 *   find app/api -name "route.ts" | xargs grep -oE
 *     "export (async )?function (GET|POST|PUT|PATCH|DELETE)"
 * — BUKAN dari ingatan CLAUDE.md ("tujuh") maupun dari angka di
 * instruksi tugas ("12"). Hasil sungguhan: 17 berkas `route.ts` menulis
 * state (20 export method tulis; tiga berkas punya dua method tulis
 * sekaligus — `media/route.ts`, `catalog/[itemUlid]/route.ts`,
 * `articles/[articleUlid]/route.ts`). Tiga method GET murni
 * (`qr/route.ts`, `invoices/[ulid]/route.ts`, `invoices/[ulid]/pdf/
 * route.ts`) TIDAK di sini sengaja — GET tanpa efek samping tidak butuh
 * `isSameOrigin` (lihat docblock `invoices/[ulid]/route.ts`).
 *
 * Tiap baris di bawah adalah SATU method pada SATU berkas — bukan satu
 * baris per berkas — karena sabotase di `catalog/[itemUlid]/route.ts`
 * (PUT) tidak boleh ikut memerahkan test DELETE-nya kalau DELETE-nya
 * tidak disabotase; granularitas method membuktikan itu (lihat laporan
 * akhir, bagian "hasil sabotase").
 *
 * Tiga subjek per baris, PERSIS cakupan Tahap 4b:
 * - `Origin` hilang → 403 (hilang DITOLAK, bukan diloloskan).
 * - Origin penyerang (`https://evil.test`) → 403.
 * - Origin benar (`https://flocity.id`, sama dengan
 *   `NEXT_PUBLIC_WEB_BASE_URL` di `tests/setup.ts`) → LOLOS dari gerbang
 *   CSRF. "Lolos" dibuktikan sebagai status BUKAN 403, bukan sebagai
 *   "berhasil" — tiap handler berhenti di titik berikutnya yang masuk
 *   akal tanpa sesi nyata (401 "sesi berakhir" untuk yang membaca
 *   `readAccessToken()`, atau balasan upstream yang di-stub 401 untuk
 *   yang langsung memanggil API Laravel) — dua kelas 401 yang BERBEDA
 *   dari 403 CSRF, cukup untuk membuktikan `isSameOrigin` tidak
 *   menghalangi permintaan ini.
 */

type Handler = (request: Request, props: unknown) => Promise<Response>;


const EXPECTED_ORIGIN = "https://flocity.id";
const ATTACKER_ORIGIN = "https://evil.test";

/**
 * Diekspor untuk `same-origin-coverage.test.ts` (audit `security`
 * 2026-12-17): daftar ini ditulis tangan, jadi ada test terpisah yang
 * membandingkannya dengan `app/api/**\/route.ts` di disk.
 */

function buildRequest(testCase: Case, origin: string | undefined): Request {
  const headers: Record<string, string> = { "Content-Type": "application/json" };
  if (origin !== undefined) headers.Origin = origin;
  return new Request(testCase.url, {
    method: testCase.method,
    headers,
    // Body generik — tidak satu pun handler di atas membacanya SEBELUM
    // `isSameOrigin`/token check (dibuktikan dari urutan kode tiap
    // berkas; lihat laporan akhir). Aman dipakai apa adanya untuk
    // endpoint multipart juga, karena `request.formData()` di sana baru
    // dipanggil sesudah titik yang sama.
    body: JSON.stringify({}),
  });
}

async function callHandler(testCase: Case, origin: string | undefined): Promise<Response> {
  const mod = (await import(/* @vite-ignore */ testCase.modulePath)) as Record<string, Handler>;
  const handler = mod[testCase.method];
  if (!handler) {
    throw new Error(`${testCase.modulePath} tidak mengekspor ${testCase.method}`);
  }
  const request = buildRequest(testCase, origin);
  return handler(request, { params: Promise.resolve(testCase.params ?? {}) });
}

describe("isSameOrigin — Route Handler tulis", () => {
  for (const testCase of CSRF_CASES) {
    describe(testCase.name, () => {
      test("Origin hilang -> 403", async () => {
        const res = await callHandler(testCase, undefined);
        expect(res.status).toBe(403);
      });

      test("origin penyerang -> 403", async () => {
        const res = await callHandler(testCase, ATTACKER_ORIGIN);
        expect(res.status).toBe(403);
      });

      test("origin benar -> lolos gerbang CSRF (bukan 403)", async () => {
        const res = await callHandler(testCase, EXPECTED_ORIGIN);
        expect(res.status).not.toBe(403);
      });
    });
  }
});
