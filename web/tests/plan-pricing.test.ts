import { describe, expect, it } from "vitest";
import { yearlySaving, yearlySavingText } from "@/lib/plan-pricing";

describe("yearlySaving", () => {
  it("menghitung hemat dan bulan gratis dari dua harga paket", () => {
    expect(yearlySaving(20000, 200000)).toEqual({ amount: 40000, freeMonths: 2 });
    expect(yearlySaving(100000, 1000000)).toEqual({ amount: 200000, freeMonths: 2 });
  });

  // Pembanding: harga yang diubah admin harus mengubah hasilnya. Kalau
  // "2 bulan" di-hardcode, kasus ini tetap mengembalikan 2.
  it("mengikuti harga yang berubah, bukan angka tetap", () => {
    expect(yearlySaving(20000, 180000)).toEqual({ amount: 60000, freeMonths: 3 });
  });

  it("tidak mengklaim bulan gratis saat hemat bukan kelipatan harga bulanan", () => {
    expect(yearlySaving(20000, 210000)).toEqual({ amount: 30000, freeMonths: null });
  });

  it("null saat tahunan tidak lebih murah, kosong, atau paket gratis", () => {
    expect(yearlySaving(20000, 240000)).toBeNull();
    expect(yearlySaving(20000, 250000)).toBeNull();
    expect(yearlySaving(20000, null)).toBeNull();
    expect(yearlySaving(0, 0)).toBeNull();
    expect(yearlySaving(20000, 0)).toBeNull();
  });
});

describe("yearlySavingText", () => {
  it("menulis harga utuh dan bulan gratis hanya bila tepat", () => {
    expect(yearlySavingText(20000, 200000)).toBe("hemat Rp40.000 (2 bulan gratis)");
    expect(yearlySavingText(20000, 210000)).toBe("hemat Rp30.000");
    expect(yearlySavingText(20000, 240000)).toBeNull();
  });
});
