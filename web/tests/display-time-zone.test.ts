import { readdirSync, readFileSync } from "node:fs";
import { join } from "node:path";
import { afterAll, beforeAll, describe, expect, it } from "vitest";
import { formatWib } from "@/lib/ads-format";
import { formatVerifiedDate } from "@/lib/layanan-format";
import {
  formatTanggal,
  formatTanggalRingkas,
  formatTanggalWaktu,
  formatTanggalWaktuRingkas,
} from "@/lib/utils";

/**
 * Server production biasanya UTC, laptop dev WIB. Format tanggal tanpa
 * `timeZone` benar di laptop dan mundur sehari di server, jadi zona
 * proses dipaksa UTC di sini.
 */
const WEB = join(__dirname, "..");
const originalTz = process.env.TZ;

beforeAll(() => {
  process.env.TZ = "UTC";
});
afterAll(() => {
  if (originalTz === undefined) delete process.env.TZ;
  else process.env.TZ = originalTz;
});

describe("tanggal tampil dalam WIB di server UTC", () => {
  // 01.00 WIB tanggal 1 Januari, masih 31 Desember menurut UTC.
  const dini = "2026-12-31T18:00:00Z";

  it("zona proses benar-benar UTC", () => {
    expect(new Date(dini).getDate()).toBe(31);
  });

  it.each([
    ["formatTanggal", formatTanggal],
    ["formatTanggalRingkas", formatTanggalRingkas],
    ["formatTanggalWaktu", formatTanggalWaktu],
    ["formatTanggalWaktuRingkas", formatTanggalWaktuRingkas],
    ["formatVerifiedDate", formatVerifiedDate],
    ["formatWib", formatWib],
  ])("%s", (_name, format) => {
    expect(format(dini)).toMatch(/^1 Jan(uari)? 2027/);
    expect(format("2026-12-31T16:00:00Z")).toMatch(/^31 Des(ember)? 2026/);
  });
});

/** Pemanggilan format tanggal yang tidak menyebut `timeZone`. */
function offenders(source: string): string[] {
  const found: string[] = [];
  for (const match of source.matchAll(/new Intl\.DateTimeFormat\(|\.toLocale(?:Date|Time)String\(|new Date\([^)]*\)\.toLocaleString\(/g)) {
    let depth = 1;
    let end = match.index + match[0].length;
    while (depth > 0 && end < source.length) {
      if (source[end] === "(") depth++;
      if (source[end] === ")") depth--;
      end++;
    }
    const call = source.slice(match.index, end);
    if (!call.includes("timeZone:")) found.push(call);
  }
  return found;
}

describe("setiap format tanggal di web menyebut zona waktunya", () => {
  it("pemindai menangkap pelanggar dan meloloskan yang benar", () => {
    expect(offenders('new Date(x).toLocaleString("id-ID")')).toHaveLength(1);
    expect(offenders('d.toLocaleDateString("id-ID", { day: "numeric" })')).toHaveLength(1);
    expect(offenders('new Intl.DateTimeFormat("id-ID", { day: "numeric" }).format(d)')).toHaveLength(1);
    expect(offenders('new Intl.DateTimeFormat("id-ID", { timeZone: "UTC" }).format(d)')).toHaveLength(0);
    expect(offenders('total.toLocaleString("id-ID")')).toHaveLength(0);
  });

  it("nol pelanggar di app, components, dan lib", () => {
    const files = ["app", "components", "lib"].flatMap((dir) =>
      readdirSync(join(WEB, dir), { recursive: true, encoding: "utf8" })
        .filter((file) => /\.tsx?$/.test(file))
        .map((file) => join(dir, file))
    );
    expect(files.length).toBeGreaterThan(100);

    const bad = files.flatMap((file) =>
      offenders(readFileSync(join(WEB, file), "utf8")).map((call) => `${file}: ${call}`)
    );
    expect(bad).toEqual([]);
  });
});
