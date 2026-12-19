import { readFileSync } from "node:fs";
import { join } from "node:path";
import { describe, expect, it } from "vitest";
import { cn, FC_FONT_SIZES } from "@/lib/cn";

/**
 * `cn` bawaan membaca `text-fc-tag` sebagai warna dan membuangnya saat
 * bertemu `text-white` — setiap tombol dan badge sempat tampil 16px.
 * Daftar token dibaca dari globals.css di DISK, bukan diketik ulang:
 * token ukuran baru yang lupa didaftarkan di lib/cn.ts memerahkan test ini.
 */
const css = readFileSync(join(__dirname, "..", "app", "globals.css"), "utf8");
const tokensOnDisk = [...css.matchAll(/--text-(fc-[a-z0-9-]+?):/g)]
  .map((match) => match[1])
  .filter((name) => !name.includes("--"));

describe("cn mengenal skala tipografi Flo City", () => {
  it("setiap --text-fc-* di globals.css terdaftar sebagai ukuran huruf", () => {
    expect(tokensOnDisk.length).toBeGreaterThan(5);
    expect([...FC_FONT_SIZES].sort()).toEqual([...new Set(tokensOnDisk)].sort());
  });

  it.each(tokensOnDisk)("text-%s tidak dibuang oleh warna teks", (token) => {
    expect(cn(`text-${token}`, "text-white")).toBe(`text-${token} text-white`);
  });

  it("dua ukuran tetap saling menimpa — yang terakhir menang", () => {
    expect(cn("text-fc-body", "text-fc-tag")).toBe("text-fc-tag");
  });
});
