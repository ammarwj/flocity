import { describe, expect, it } from "vitest";
import type { DirectoryArea } from "@/lib/api/types";
import { areaPath, areaTitle, citiesOf, indexableAreaPaths, totalsByCategory } from "@/lib/directory-area";

const kupang = { code: "5371", slug: "kota-kupang", name: "Kota Kupang", province: { code: "53", name: "NTT" } };
const ende = { code: "5308", slug: "kabupaten-ende", name: "Kabupaten Ende", province: { code: "53", name: "NTT" } };
const areas: DirectoryArea[] = [
  { category: null, regency: null, total: 5 },
  { category: null, regency: kupang, total: 3 },
  { category: null, regency: ende, total: 1 },
  { category: "kuliner", regency: null, total: 3 },
  { category: "kuliner", regency: kupang, total: 2 },
  { category: "kuliner", regency: ende, total: 1 },
  { category: "olahraga", regency: null, total: 1 },
];

describe("halaman per kota dan kategori", () => {
  it("alamat dan judul untuk keempat kombinasi", () => {
    expect([areaPath(null), areaPath("kuliner"), areaPath(null, "kota-kupang"), areaPath("kuliner", "kota-kupang")]).toEqual([
      "/direktori",
      "/direktori/kuliner",
      "/direktori/semua/kota-kupang",
      "/direktori/kuliner/kota-kupang",
    ]);
    expect(areaTitle("Kuliner", "Kota Kupang")).toBe("Kuliner di Kota Kupang");
    expect(areaTitle(null, "Kota Kupang")).toBe("Direktori Kota Kupang");
    expect(areaTitle("Kuliner", null)).toBe("Kuliner");
  });

  it("sitemap hanya memuat yang berisi dua atau lebih, tanpa mengulang /direktori", () => {
    expect(indexableAreaPaths(areas)).toEqual([
      "/direktori/semua/kota-kupang",
      "/direktori/kuliner",
      "/direktori/kuliner/kota-kupang",
    ]);
  });

  it("kota dan jumlah tidak tercampur antarkategori", () => {
    expect(citiesOf(areas, "olahraga")).toEqual([]);
    expect(citiesOf(areas, "kuliner").map((city) => [city.slug, city.total])).toEqual([["kota-kupang", 2], ["kabupaten-ende", 1]]);
    expect(totalsByCategory(areas, "kota-kupang").get("kuliner")).toBe(2);
    expect(totalsByCategory(areas, null).get("kuliner")).toBe(3);
    expect(totalsByCategory(areas, "kota-kupang").has("olahraga")).toBe(false);
  });
});
