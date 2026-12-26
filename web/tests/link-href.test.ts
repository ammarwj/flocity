import { describe, expect, it } from "vitest";
import { toHref } from "@/lib/link-href";

describe("toHref", () => {
  it("melengkapi alamat yang diketik tanpa https", () => {
    expect(toHref(" flocity.id/paket ")).toBe("https://flocity.id/paket");
    expect(toHref("http://contoh.id")).toBe("http://contoh.id/");
    expect(toHref("halo@contoh.id")).toBe("mailto:halo@contoh.id");
  });

  it("menolak skema berbahaya dan yang bukan alamat", () => {
    for (const value of ["", "javascript:alert(1)", "data:text/html,x", "dua kata.id", "kontak"]) {
      expect(toHref(value), value).toBeNull();
    }
  });
});
