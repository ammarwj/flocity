import { beforeEach, describe, expect, test, vi } from "vitest";

/**
 * Perilaku Route Handler formulir & analitik di LUAR gerbang CSRF
 * (yang dicakup `same-origin.test.ts`). Fokusnya header yang, kalau
 * hilang, membuat angka palsu tanpa satu pun status berubah:
 *
 * - `/api/events` WAJIB meneruskan IP pengunjung DAN user agent
 *   pengunjung. Tanpa `X-Client-User-Agent`, semua pengunjung satu IP
 *   memakai UA proses Next dan `visitor_hash`-nya identik — "pengunjung
 *   unik" jadi angka palsu (dua kali sudah jadi temuan).
 * - kiriman formulir WAJIB meneruskan IP pengunjung (rate limit dan
 *   `ip_hash` per pengirim, bukan satu nilai untuk semua).
 * - tautan unduh QR meneruskan `download=1`, pratinjau tidak.
 */

const ORIGIN = "https://flocity.id";

function stubFetch(status: number, body: unknown = {}) {
  const fn = vi.fn<typeof fetch>(
    async () =>
      new Response(status === 204 ? null : JSON.stringify(body), {
        status,
        headers: { "Content-Type": "application/json" },
      })
  );
  vi.stubGlobal("fetch", fn);
  return fn;
}

function headersOf(fn: ReturnType<typeof stubFetch>): Record<string, string> {
  return (fn.mock.calls[0][1]?.headers ?? {}) as Record<string, string>;
}

describe("POST /api/events", () => {
  beforeEach(() => vi.unstubAllGlobals());

  test("meneruskan IP pengunjung dan user agent pengunjung ke API", async () => {
    const upstream = stubFetch(204);
    const { POST } = await import("@/app/api/events/route");

    const res = await POST(
      new Request(`${ORIGIN}/api/events`, {
        method: "POST",
        headers: {
          Origin: ORIGIN,
          "Content-Type": "application/json",
          "x-real-ip": "203.0.113.7",
          "user-agent": "PengunjungBrowser/1.0",
        },
        body: JSON.stringify({ slug: "warung-bu-ani", type: "view", referrer: "https://google.com" }),
      })
    );

    expect(res.status).toBe(204);
    expect(String(upstream.mock.calls[0][0])).toBe(
      "https://api.flocity.id/api/entities/warung-bu-ani/events"
    );
    const headers = headersOf(upstream);
    expect(headers["X-Forwarded-For"]).toBe("203.0.113.7");
    expect(headers["X-Client-User-Agent"]).toBe("PengunjungBrowser/1.0");
  });

  test("dua pengunjung berbeda menghasilkan header berbeda", async () => {
    const { POST } = await import("@/app/api/events/route");
    const seen: Array<[string, string]> = [];

    for (const [ip, ua] of [
      ["203.0.113.7", "Browser-A"],
      ["203.0.113.8", "Browser-B"],
    ]) {
      const upstream = stubFetch(204);
      await POST(
        new Request(`${ORIGIN}/api/events`, {
          method: "POST",
          headers: {
            Origin: ORIGIN,
            "Content-Type": "application/json",
            "x-real-ip": ip,
            "user-agent": ua,
          },
          body: JSON.stringify({ slug: "x", type: "view" }),
        })
      );
      const h = headersOf(upstream);
      seen.push([h["X-Forwarded-For"], h["X-Client-User-Agent"]]);
    }

    expect(seen[0]).not.toEqual(seen[1]);
  });

  test("slug di path di-encode, tidak bisa membelokkan path API", async () => {
    const upstream = stubFetch(204);
    const { POST } = await import("@/app/api/events/route");

    await POST(
      new Request(`${ORIGIN}/api/events`, {
        method: "POST",
        headers: { Origin: ORIGIN, "Content-Type": "application/json" },
        body: JSON.stringify({ slug: "../admin/users", type: "view" }),
      })
    );

    expect(String(upstream.mock.calls[0][0])).toBe(
      "https://api.flocity.id/api/entities/..%2Fadmin%2Fusers/events"
    );
  });

  test("bentuk salah -> 422, API tidak dipanggil", async () => {
    const upstream = stubFetch(204);
    const { POST } = await import("@/app/api/events/route");

    const res = await POST(
      new Request(`${ORIGIN}/api/events`, {
        method: "POST",
        headers: { Origin: ORIGIN, "Content-Type": "application/json" },
        body: JSON.stringify({ type: "view" }),
      })
    );

    expect(res.status).toBe(422);
    expect(upstream).not.toHaveBeenCalled();
  });
});

describe("POST /api/public-forms/[slug]/[formSlug]", () => {
  beforeEach(() => vi.unstubAllGlobals());

  async function submit(upstreamStatus: number, upstreamBody: unknown = {}) {
    const upstream = stubFetch(upstreamStatus, upstreamBody);
    const { POST } = await import("@/app/api/public-forms/[slug]/[formSlug]/route");
    const res = await POST(
      new Request(`${ORIGIN}/api/public-forms/warung/pesan`, {
        method: "POST",
        headers: {
          Origin: ORIGIN,
          "Content-Type": "application/json",
          "x-real-ip": "198.51.100.4",
        },
        body: JSON.stringify({ data: { a: "b" } }),
      }),
      { params: Promise.resolve({ slug: "warung", formSlug: "pesan" }) }
    );
    return { res, upstream };
  }

  test("meneruskan IP pengunjung dan tidak mengirim Authorization", async () => {
    const { res, upstream } = await submit(201, { message: "Terima kasih." });
    expect(res.status).toBe(201);
    const headers = headersOf(upstream);
    expect(headers["X-Forwarded-For"]).toBe("198.51.100.4");
    expect(headers.Authorization).toBeUndefined();
    expect(String(upstream.mock.calls[0][0])).toBe(
      "https://api.flocity.id/api/entities/warung/forms/pesan/submissions"
    );
  });

  test("429 dari API -> kalimat manusiawi, bukan teks mentah", async () => {
    const { res } = await submit(429, { message: "Too Many Attempts." });
    expect(res.status).toBe(429);
    const body = await res.json();
    expect(body.message).not.toMatch(/too many/i);
  });

  test("404 dari API -> satu kalimat yang sama untuk semua sebab", async () => {
    const { res } = await submit(404, { message: "Profil belum dipublikasikan." });
    expect(res.status).toBe(404);
    const body = await res.json();
    expect(body.message).toBe("Formulir ini sudah tidak menerima kiriman.");
  });

  test("422 meneruskan error per isian apa adanya", async () => {
    const { res } = await submit(422, {
      message: "Invalid.",
      errors: { "data.abc": ["Nama wajib diisi."] },
    });
    expect(res.status).toBe(422);
    expect((await res.json()).errors).toEqual({ "data.abc": ["Nama wajib diisi."] });
  });
});

describe("GET /api/entities/[ulid]/qr — download=1", () => {
  beforeEach(() => vi.unstubAllGlobals());

  async function fetchQr(query: string) {
    // readAccessToken dimock `null` di tests/setup.ts; handler QR butuh token.
    vi.doMock("@/lib/auth/session", () => ({ readAccessToken: async () => "tok" }));
    vi.resetModules();
    const upstream = vi.fn<typeof fetch>(
      async () =>
        new Response("<svg/>", { status: 200, headers: { "Content-Type": "image/svg+xml" } })
    );
    vi.stubGlobal("fetch", upstream);
    const { GET } = await import("@/app/api/entities/[ulid]/qr/route");
    await GET(new Request(`${ORIGIN}/api/entities/e1/qr${query}`), {
      params: Promise.resolve({ ulid: "e1" }),
    });
    vi.doUnmock("@/lib/auth/session");
    return String(upstream.mock.calls[0][0]);
  }

  test("tautan unduh meneruskan download=1", async () => {
    expect(await fetchQr("?download=1")).toBe("https://api.flocity.id/api/entities/e1/qr?download=1");
  });

  test("pratinjau (tanpa parameter) TIDAK membawa download", async () => {
    expect(await fetchQr("")).toBe("https://api.flocity.id/api/entities/e1/qr");
  });

  test("nilai selain 1 tidak diteruskan", async () => {
    expect(await fetchQr("?download=true")).not.toContain("download");
  });
});
