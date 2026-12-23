import { beforeEach, describe, expect, test, vi } from "vitest";

/**
 * Pertukaran cookie "masuk sebagai" (lib/auth/session.ts). Toko cookie di
 * sini hidup di memori, menggantikan mock kosong `tests/setup.ts`, supaya
 * yang diuji benar-benar nilai yang tertinggal di browser.
 *
 * Yang dijaga: seluruh aplikasi hanya membaca `fc_at`, jadi selama
 * menyamar `fc_at` berisi token pengguna (muat ulang = tetap pengguna), dan
 * token admin hanya kembali lewat `restoreAdminSession()`.
 */
const jar = new Map<string, { value: string; maxAge?: number; httpOnly?: boolean }>();

vi.mock("next/headers", () => ({
  cookies: async () => ({
    get: (name: string) => (jar.has(name) ? { name, value: jar.get(name)!.value } : undefined),
    set: (name: string, value: string, options: { maxAge?: number; httpOnly?: boolean } = {}) => {
      jar.set(name, { value, ...options });
    },
    delete: (name: string) => {
      jar.delete(name);
    },
  }),
  headers: async () => new Headers(),
}));

const session = await import("@/lib/auth/session");

const ADMIN = "token-admin";
const USER = "token-pengguna";

async function signInAdmin() {
  await session.writeSession({ accessToken: ADMIN, expiresIn: 3600 });
}

async function startImpersonation() {
  expect(await session.stashAdminSession()).toBe(true);
  await session.writeSession({ accessToken: USER, expiresIn: 3600 });
}

beforeEach(() => {
  jar.clear();
});

describe("masuk sebagai: pertukaran cookie", () => {
  test("selama menyamar fc_at berisi token pengguna, token admin di simpanan httpOnly", async () => {
    await signInAdmin();
    await startImpersonation();

    expect(await session.readAccessToken()).toBe(USER);
    expect(await session.readStashedAdminToken()).toBe(ADMIN);
    expect(jar.get("fc_imp_admin")?.httpOnly).toBe(true);
  });

  test("tombol Kembali mengembalikan token admin dan menghapus simpanan", async () => {
    await signInAdmin();
    await startImpersonation();

    expect(await session.restoreAdminSession()).toBe(true);

    expect(await session.readAccessToken()).toBe(ADMIN);
    expect(await session.readStashedAdminToken()).toBeNull();
  });

  test("simpanan kedaluwarsa tidak dipulihkan", async () => {
    await signInAdmin();
    await startImpersonation();
    jar.set("fc_imp_admin_exp", { value: String(Date.now() - 1000) });

    expect(await session.restoreAdminSession()).toBe(false);
    expect(await session.readStashedAdminToken()).toBeNull();
  });

  test("tanpa sesi admin yang hidup, penyamaran tidak bisa dimulai", async () => {
    expect(await session.stashAdminSession()).toBe(false);
    expect(await session.readStashedAdminToken()).toBeNull();
  });

  test("clearSession ikut menghapus token admin di simpanan", async () => {
    await signInAdmin();
    await startImpersonation();

    await session.clearSession();

    expect(await session.readAccessToken()).toBeNull();
    expect(await session.readStashedAdminToken()).toBeNull();
  });
});
