import { readdirSync, readFileSync } from "node:fs";
import { join, relative } from "node:path";
import { describe, expect, test } from "vitest";

import { CSRF_CASES } from "./csrf-cases";

/**
 * Audit `security` 2026-12-17.
 *
 * `same-origin.test.ts` membuktikan `isSameOrigin` jalan di setiap Route
 * Handler tulis yang ADA DI DAFTARNYA — dan daftarnya ditulis tangan.
 * Itu memindahkan lubang "handler kedelapan yang lupa memanggilnya akan
 * mendarat hijau" satu tingkat ke atas: handler ke-27 yang lupa
 * DIDAFTARKAN juga mendarat hijau, karena nol test membaca disk.
 *
 * Test ini membaca `app/api/**\/route.ts` dari DISK, mengumpulkan setiap
 * `export function POST|PUT|PATCH|DELETE`, lalu menuntut tiap pasangan
 * (berkas, method) punya baris di `CSRF_CASES`. Ia merah saat Route
 * Handler tulis baru mendarat tanpa baris test — bukan saat
 * `isSameOrigin` dicabut (itu tugas `same-origin.test.ts`).
 *
 * GET sengaja di luar cakupan: GET tanpa efek samping tidak butuh
 * gerbang CSRF (lihat docblock `invoices/[ulid]/route.ts`).
 */

const API_DIR = join(import.meta.dirname, "..", "..", "app", "api");
const WRITE_METHODS = ["POST", "PUT", "PATCH", "DELETE"] as const;

function routeFiles(dir: string): string[] {
  const found: string[] = [];

  for (const entry of readdirSync(dir, { withFileTypes: true })) {
    const full = join(dir, entry.name);
    if (entry.isDirectory()) {
      found.push(...routeFiles(full));
    } else if (entry.name === "route.ts") {
      found.push(full);
    }
  }

  return found;
}

/** `app/api/entities/[ulid]/forms/route.ts` → `@/app/api/entities/[ulid]/forms/route` */
function modulePathOf(file: string): string {
  const rel = relative(join(import.meta.dirname, "..", ".."), file).replace(/\\/g, "/");

  return `@/${rel.replace(/\.ts$/, "")}`;
}

const onDisk = routeFiles(API_DIR).flatMap((file) => {
  const source = readFileSync(file, "utf8");

  return WRITE_METHODS.filter((method) =>
    new RegExp(`export\\s+(async\\s+)?function\\s+${method}\\s*\\(`).test(source)
  ).map((method) => ({ modulePath: modulePathOf(file), method }));
});

describe("cakupan daftar CSRF", () => {
  test("ada Route Handler tulis yang terbaca dari disk", () => {
    // Jaring pengaman untuk test ini sendiri: pembaca disk yang menemukan
    // nol berkas akan hijau selamanya tanpa membuktikan apa pun.
    expect(onDisk.length).toBeGreaterThanOrEqual(20);
  });

  test("setiap (berkas, method) tulis punya baris di same-origin.test.ts", () => {
    const listed = new Set(CSRF_CASES.map((c) => `${c.modulePath} ${c.method}`));
    const missing = onDisk
      .map((h) => `${h.modulePath} ${h.method}`)
      .filter((key) => !listed.has(key))
      .sort();

    expect(missing).toEqual([]);
  });

  test("tidak ada baris daftar yang menunjuk handler yang sudah tidak ada", () => {
    const actual = new Set(onDisk.map((h) => `${h.modulePath} ${h.method}`));
    const stale = CSRF_CASES.map((c) => `${c.modulePath} ${c.method}`)
      .filter((key) => !actual.has(key))
      .sort();

    expect(stale).toEqual([]);
  });
});
