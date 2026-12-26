import { describe, expect, test } from "vitest";
import { openingHoursSchema, statusDetail } from "@/lib/opening-hours";
import { operatingHoursRows } from "@/lib/layanan-format";

describe("jam buka", () => {
  test.each([
    [{ is_open: true, closes_at: "17:00" }, "WITA", "Tutup pukul 17.00 WITA"],
    [{ is_open: true, closes_at: null }, "WIB", "24 jam"],
    [{ is_open: false, opens_at: "08:00", opens_in_days: 0, opens_on: "mon" }, "WIB", "Buka pukul 08.00 WIB"],
    [{ is_open: false, opens_at: "08:00", opens_in_days: 1, opens_on: "tue" }, "WIB", "Buka besok pukul 08.00 WIB"],
    [{ is_open: false, opens_at: "08:00", opens_in_days: 3, opens_on: "thu" }, null, "Buka Kamis pukul 08.00"],
  ] as const)("%o", (status, zone, text) => expect(statusDetail(status, zone)).toBe(text));

  test("hari tutup tidak masuk structured data, tetapi ditulis di tabel", () => {
    const hours = { mon: { open: "08:00", close: "17:00" }, tue: null };

    expect(openingHoursSchema(hours).map((item) => item.dayOfWeek)).toEqual(["Monday"]);
    expect(operatingHoursRows(hours)).toEqual([
      { label: "Senin", text: "08.00 - 17.00" },
      { label: "Selasa", text: "Tutup" },
    ]);
    expect(openingHoursSchema({ always_open: true })[0].dayOfWeek).toHaveLength(7);
  });
});
