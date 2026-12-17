import { defineConfig } from "vitest/config";

/**
 * Runner test `web/` (Phase 4 Tahap 4b, docs/phase4-progress.md
 * §0.0d/"Tahap 4b"). Vitest dipilih lewat Context7 (`/vitest-dev/vitest`,
 * 2026-12-11): Vite-native (cocok `bun run`/ESM Next.js 16 tanpa
 * transpile Babel terpisah), `tsconfigPaths()` meresolusi alias `@/*`
 * yang SELURUH kode `web/` sudah pakai, dan Bun menjalankannya langsung
 * lewat `bunx vitest` tanpa konfigurasi tambahan.
 *
 * `environment: "node"` — cakupan Tahap 4b sengaja HANYA Route Handler
 * (fungsi Node biasa, bukan komponen DOM) + dua gate server-side
 * (`AccessDenied` dibaca sebagai hasil pemanggilan fungsi React Server
 * Component, bukan di-mount ke DOM). Tidak ada jsdom/happy-dom di sini
 * — CLAUDE.md "Yang sengaja TIDAK dikerjakan": nol test komponen visual,
 * nol snapshot DOM, nol e2e browser; itu tetap CDP manual (lihat laporan
 * akhir tugas ini).
 */
export default defineConfig({
  resolve: {
    tsconfigPaths: true,
  },
  test: {
    environment: "node",
    setupFiles: ["./tests/setup.ts"],
    include: ["tests/**/*.test.ts"],
  },
});
