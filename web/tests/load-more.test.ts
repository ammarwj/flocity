import { describe, expect, test, vi } from "vitest";
import { loadUpTo } from "@/lib/load-more";

/** API tiruan berisi `total` angka, dengan batas per_page 100 seperti aslinya. */
function fakeApi(total: number) {
  return vi.fn(async ({ page, per_page }: { page: number; per_page: number }) => {
    const size = Math.min(per_page, 100);
    const all = Array.from({ length: total }, (_, i) => i);
    return { data: all.slice((page - 1) * size, page * size), meta: { total } } as never;
  });
}

describe("loadUpTo", () => {
  test("halaman berikutnya memuat yang lama DAN yang baru, tanpa kembar", async () => {
    const first = await loadUpTo<number>(undefined, fakeApi(164));
    const third = await loadUpTo<number>("3", fakeApi(164));

    expect(first.data).toHaveLength(20);
    expect(first.nextPage).toBe(2);
    expect(third.data).toEqual(Array.from({ length: 60 }, (_, i) => i));
  });

  test("melewati batas 100 per panggilan, dan berhenti saat habis", async () => {
    const api = fakeApi(164);
    const result = await loadUpTo<number>("9", api);

    expect(api).toHaveBeenCalledTimes(2);
    expect(new Set(result.data).size).toBe(164);
    expect(result.nextPage).toBeNull();
  });

  test("nilai page yang aneh atau raksasa tidak menembak API berkali-kali", async () => {
    for (const page of ["abc", "-4", "1.5", ["2", "3"]]) {
      expect((await loadUpTo<number>(page, fakeApi(164))).data).toHaveLength(20);
    }
    const api = fakeApi(9999);
    const huge = await loadUpTo<number>("1000000", api);
    expect(api).toHaveBeenCalledTimes(5);
    expect(huge.data).toHaveLength(500);
    expect(huge.nextPage).toBeNull();
  });
});
