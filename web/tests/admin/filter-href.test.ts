import { describe, expect, it } from "vitest";
import { filterHref } from "@/components/shell/filter-bar";

describe("filterHref", () => {
  it("membawa filter lain, membuang yang kosong", () => {
    expect(filterHref("/admin/layanan", { published: "0", category: "" })).toBe("/admin/layanan?published=0");
    expect(filterHref("/admin/layanan", { published: "0", category: "polisi" })).toBe(
      "/admin/layanan?published=0&category=polisi"
    );
  });

  it("tanpa filter kembali ke alamat polos", () => {
    expect(filterHref("/admin/layanan", { published: "", category: undefined })).toBe("/admin/layanan");
  });
});
