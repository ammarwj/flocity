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

describe("proxy — redirect slug layanan publik", () => {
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
