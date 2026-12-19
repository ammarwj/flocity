import { beforeEach, describe, expect, test, vi } from "vitest";

/**
 * `/api/auth/session-expired` — pemutus loop `/masuk` ↔ `/dashboard`.
 *
 * Yang dibandingkan adalah syarat penghapusan cookie: token yang DITOLAK
 * API dihapus, token yang SAH tidak. Test satu subjek ("cookie terhapus")
 * akan hijau walau route ini menghapus sesi siapa pun yang membukanya —
 * dan itu persis lubang logout-paksa yang membuat GET ini aman tanpa
 * `isSameOrigin`.
 */

const cookieStore = vi.hoisted(() => ({
  token: undefined as string | undefined,
  deleted: [] as string[],
}));

vi.mock("next/headers", () => ({
  cookies: async () => ({
    get: (name: string) =>
      name === "fc_at" && cookieStore.token ? { name, value: cookieStore.token } : undefined,
    set: () => {},
    delete: (name: string) => {
      cookieStore.deleted.push(name);
    },
  }),
  headers: async () => new Headers(),
}));

import { GET } from "@/app/api/auth/session-expired/route";
import { apiFetchAuthed } from "@/lib/api/authed-client";

function stubApi(status: number) {
  const spy = vi.fn(async () => new Response("{}", { status }));
  vi.stubGlobal("fetch", spy);
  return spy;
}

beforeEach(() => {
  cookieStore.token = undefined;
  cookieStore.deleted = [];
});

describe("session-expired — hanya token yang ditolak API yang dihapus", () => {
  test("token DITOLAK API (401) → cookie dihapus, 303 ke /masuk", async () => {
    cookieStore.token = "token-dicabut";
    const api = stubApi(401);

    const res = await GET();

    expect(api).toHaveBeenCalledWith(
      "https://api.flocity.id/api/auth/me",
      expect.objectContaining({
        headers: expect.objectContaining({ Authorization: "Bearer token-dicabut" }),
      })
    );
    expect(cookieStore.deleted).toContain("fc_at");
    expect(res.status).toBe(303);
    expect(res.headers.get("location")).toBe("https://flocity.id/masuk");
  });

  test("token SAH (200) → cookie TIDAK dihapus (situs lain tidak bisa memaksa logout)", async () => {
    cookieStore.token = "token-sah";
    stubApi(200);

    const res = await GET();

    expect(cookieStore.deleted).toEqual([]);
    expect(res.status).toBe(303);
  });

  test("API tidak terjangkau → cookie TIDAK dihapus", async () => {
    cookieStore.token = "token-sah";
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => {
        throw new TypeError("fetch failed");
      })
    );

    await GET();

    expect(cookieStore.deleted).toEqual([]);
  });

  test("tanpa cookie → API tidak dipanggil sama sekali", async () => {
    const api = stubApi(401);

    const res = await GET();

    expect(api).not.toHaveBeenCalled();
    expect(res.headers.get("location")).toBe("https://flocity.id/masuk");
  });
});

describe("apiFetchAuthed — tujuan redirect", () => {
  test("401 dari API → ke session-expired, BUKAN langsung /masuk (loop dengan proxy)", async () => {
    cookieStore.token = "token-dicabut";
    stubApi(401);

    await expect(apiFetchAuthed("/api/entities")).rejects.toThrow(
      "NEXT_REDIRECT:/api/auth/session-expired"
    );
  });

  test("tanpa cookie → langsung /masuk (tidak ada cookie yang perlu dibersihkan)", async () => {
    await expect(apiFetchAuthed("/api/entities")).rejects.toThrow("NEXT_REDIRECT:/masuk");
  });
});
