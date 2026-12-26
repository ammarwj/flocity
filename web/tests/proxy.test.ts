import { describe, expect, test, vi, beforeEach } from "vitest";

/**
 * Cakupan minimal #3 Tahap 4b: redirect 308 `proxy.ts`
 * (docs/phase4-progress.md "Tahap 4b"). Dua subjek: slug lama → 308 ke
 * slug kanonik; slug kanonik → lanjut (`NextResponse.next()`), bukan
 * redirect.
 *
 * `proxy()` sendiri memanggil `fetch` langsung ke
 * `NEXT_PUBLIC_API_BASE_URL` (bukan lewat `lib/api/*`) — di-stub per
 * test, BUKAN lewat `tests/setup.ts` (stub default di sana membalas
 * 401 generik tanpa `data.canonical_slug`, cukup untuk test
 * `same-origin` tapi tidak untuk test ini).
 */

import { proxy } from "@/proxy";
import { NextRequest } from "next/server";

function request(pathname: string): NextRequest {
  return new NextRequest(new URL(`https://flocity.id${pathname}`));
}

describe("proxy: redirect slug layanan publik", () => {
  beforeEach(() => {
    vi.unstubAllGlobals();
  });

  test("slug LAMA -> 308 ke slug kanonik, path artikel/segmen lain utuh", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(async () =>
        new Response(JSON.stringify({ data: { canonical_slug: "puskesmas-baru" } }), {
          status: 200,
          headers: { "Content-Type": "application/json" },
        })
      )
    );

    const res = await proxy(request("/layanan/puskesmas-lama"));

    expect(res.status).toBe(308);
    expect(res.headers.get("location")).toBe("https://flocity.id/layanan/puskesmas-baru");
  });

  test("slug KANONIK -> lanjut (bukan redirect)", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(async () =>
        new Response(JSON.stringify({ data: { canonical_slug: "puskesmas-baru" } }), {
          status: 200,
          headers: { "Content-Type": "application/json" },
        })
      )
    );

    const res = await proxy(request("/layanan/puskesmas-baru"));

    // `NextResponse.next()` TIDAK membalas status redirect — ia
    // menandai lanjut lewat header internal `x-middleware-next`, status
    // defaultnya 200.
    expect(res.status).not.toBe(308);
  });

  test("/layanan/darurat TIDAK pernah dicek ke API (rute statis)", async () => {
    const fetchSpy = vi.fn();
    vi.stubGlobal("fetch", fetchSpy);

    const res = await proxy(request("/layanan/darurat"));

    expect(fetchSpy).not.toHaveBeenCalled();
    expect(res.status).not.toBe(308);
  });
});

/**
 * `/masuk` dan `/daftar` untuk pengguna yang sudah masuk. Pembandingnya
 * permintaan yang SAMA tanpa cookie: test "dengan cookie → 307" saja akan
 * hijau walau proxy mengalihkan semua orang, termasuk tamu yang justru
 * butuh form-nya.
 */
describe("proxy: halaman tamu saat sudah masuk", () => {
  function withSession(pathname: string): NextRequest {
    const req = request(pathname);
    req.cookies.set("fc_at", "token-apa-saja");
    return req;
  }

  test.each(["/masuk", "/daftar"])("%s DENGAN sesi → 307 ke /dashboard", async (path) => {
    const res = await proxy(withSession(path));

    expect(res.status).toBe(307);
    expect(res.headers.get("location")).toBe("https://flocity.id/dashboard");
  });

  test.each(["/masuk", "/daftar"])("%s TANPA sesi → lanjut ke form", async (path) => {
    const res = await proxy(request(path));

    expect(res.status).not.toBe(307);
    expect(res.headers.get("location")).toBeNull();
  });

  test("cookie sesi tidak mengubah apa pun di /layanan/darurat", async () => {
    const fetchSpy = vi.fn();
    vi.stubGlobal("fetch", fetchSpy);

    const res = await proxy(withSession("/layanan/darurat"));

    expect(res.headers.get("location")).toBeNull();
    expect(fetchSpy).not.toHaveBeenCalled();
  });

  test("halaman dashboard TANPA sesi → /masuk yang kembali ke halaman itu; DENGAN sesi → lanjut", async () => {
    const path = "/dashboard/entitas/01ABC/formulir/01DEF/kiriman";
    const guest = await proxy(request(path));

    expect(guest.status).toBe(307);
    expect(guest.headers.get("location")).toBe(`https://flocity.id/masuk?next=${encodeURIComponent(path)}`);
    expect((await proxy(withSession(path))).headers.get("location")).toBeNull();
  });
});
