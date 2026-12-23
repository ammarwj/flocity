import "server-only";

import { cookies } from "next/headers";

/**
 * Penjawab tunggal "di mana token hidup" di sisi web.
 *
 * Keputusan user 2026-12-09: JWT bearer disimpan di **cookie httpOnly**,
 * bukan localStorage. CLAUDE.md ("Konsekuensi arsitektur terpisah")
 * mewajibkan token tidak bisa dibaca script pihak ketiga — localStorage
 * dan `document.cookie` keduanya terbaca script mana pun yang berhasil
 * masuk ke halaman, jadi keduanya gugur.
 *
 * Alurnya: browser mengirim kredensial ke Route Handler Next.js, Route
 * Handler memanggil `api.flocity.id`, lalu menaruh token hasilnya di
 * cookie httpOnly. Server component membaca cookie itu dan memasang
 * `Authorization: Bearer` saat memanggil API. **Kontrak API tidak
 * berubah** — API tetap hanya melihat bearer token, persis seperti klien
 * lain. Next.js adalah perantara, bukan pemilik sesi.
 *
 * `import "server-only"` bukan hiasan: ia membuat build GAGAL kalau file
 * ini pernah terseret ke bundle client. Tanpa itu, satu import yang salah
 * dari komponen `"use client"` akan diam-diam mengirim pembaca token ke
 * browser.
 */

const ACCESS_TOKEN_COOKIE = "fc_at";
const REFRESH_HINT_COOKIE = "fc_rt_exp";

/**
 * `secure` menyala di mana saja KECUALI dev di http://localhost — bukan
 * dibaca dari NODE_ENV. Alasannya: staging yang ter-build dengan
 * `NODE_ENV=production` tapi dilayani lewat http akan kehilangan
 * cookie-nya tanpa pesan error, dan yang terlihat hanyalah "login tidak
 * pernah berhasil".
 *
 * Dua hal di sini sengaja, keduanya soal **mode gagal** (temuan audit
 * keamanan 2026-12-09):
 *
 * 1. Env yang kosong **melempar**, tidak memulangkan `false`. Versi
 *    pertama memakai `?? ""` lalu `startsWith("https://")`, jadi satu
 *    typo nama variabel di panel deploy menerbitkan cookie sesi
 *    production tanpa `Secure` — token JWT ikut di permintaan http
 *    pertama apa pun, dan gejalanya nol karena login tetap berhasil.
 *    `lib/site-url.ts` sudah melempar untuk variabel yang sama persis;
 *    tidak masuk akal kalau pembawa token lebih longgar daripada
 *    pembuat URL canonical.
 *
 * 2. Syaratnya **bukan** "https terlihat" melainkan "bukan localhost".
 *    Dengan begitu nilai yang aneh — `http://flocity.id` yang sebenarnya
 *    dilayani https di belakang nginx, atau host staging yang salah
 *    tulis — tetap menghasilkan cookie `Secure`. Yang rusak kalau salah
 *    adalah login di dev, dan itu langsung kelihatan; kebalikannya tidak.
 */
function isSecureContext(): boolean {
  const base = process.env.NEXT_PUBLIC_WEB_BASE_URL;
  if (!base) {
    throw new Error("NEXT_PUBLIC_WEB_BASE_URL belum di-set: lihat web/.env.example.");
  }
  return !base.startsWith("http://localhost");
}

export type SessionTokens = {
  accessToken: string;
  /** Detik sampai kedaluwarsa, dari `expires_in` milik API. */
  expiresIn: number;
};

/** Menaruh token hasil login/register/refresh ke cookie httpOnly. */
export async function writeSession({ accessToken, expiresIn }: SessionTokens): Promise<void> {
  const store = await cookies();

  store.set(ACCESS_TOKEN_COOKIE, accessToken, {
    httpOnly: true,
    sameSite: "lax",
    secure: isSecureContext(),
    path: "/",
    maxAge: expiresIn,
  });

  // Cookie penanda — BUKAN httpOnly dan sengaja TIDAK berisi token, hanya
  // detik kedaluwarsanya. Komponen client boleh membacanya untuk tahu
  // kapan harus memicu refresh, tanpa pernah bisa menyentuh tokennya.
  store.set(REFRESH_HINT_COOKIE, String(Date.now() + expiresIn * 1000), {
    httpOnly: false,
    sameSite: "lax",
    secure: isSecureContext(),
    path: "/",
    maxAge: expiresIn,
  });
}

/**
 * Menghapus sesi. Dipanggil saat logout dan saat API membalas 401. Token
 * admin yang disimpan selama "masuk sebagai" ikut dihapus: sesi yang
 * berakhir tidak boleh meninggalkan token super admin di browser.
 */
export async function clearSession(): Promise<void> {
  const store = await cookies();
  store.delete(ACCESS_TOKEN_COOKIE);
  store.delete(REFRESH_HINT_COOKIE);
  store.delete(ADMIN_STASH_COOKIE);
  store.delete(ADMIN_STASH_EXP_COOKIE);
}

/*
 * "Masuk sebagai" (keputusan user 2026-12-23).
 *
 * Saat super admin masuk sebagai pengguna lain, token admin dipindah ke
 * cookie httpOnly TERPISAH dan `fc_at` diisi token penyamaran. Seluruh
 * aplikasi tetap hanya membaca `fc_at`, jadi muat ulang halaman memakai
 * akun pengguna itu, persis seperti yang diminta: kembali ke akun admin
 * HANYA lewat tombol "Kembali" (`/api/auth/impersonation/stop`), satu-satunya
 * pemanggil `restoreAdminSession()`.
 *
 * Token admin tidak pernah sampai ke browser sebagai nilai yang terbaca
 * script (httpOnly), sama seperti `fc_at`.
 */
const ADMIN_STASH_COOKIE = "fc_imp_admin";
const ADMIN_STASH_EXP_COOKIE = "fc_imp_admin_exp";

/** Detik tersisa token sesi sekarang, dari cookie penanda `fc_rt_exp`. */
function secondsLeft(expiresAtMs: string | undefined): number {
  const at = Number(expiresAtMs);
  if (!Number.isFinite(at)) return 0;
  return Math.floor((at - Date.now()) / 1000);
}

/**
 * Memindah token sesi sekarang (milik admin) ke cookie simpanan. Mengembalikan
 * false kalau tidak ada sesi atau sesi itu sudah habis: tanpa token admin yang
 * masih hidup, tidak ada akun untuk kembali.
 */
export async function stashAdminSession(): Promise<boolean> {
  const store = await cookies();
  const token = store.get(ACCESS_TOKEN_COOKIE)?.value;
  const expiresAt = store.get(REFRESH_HINT_COOKIE)?.value;
  const maxAge = secondsLeft(expiresAt);

  if (!token || maxAge <= 0) return false;

  const options = {
    httpOnly: true,
    sameSite: "lax" as const,
    secure: isSecureContext(),
    path: "/",
    maxAge,
  };
  store.set(ADMIN_STASH_COOKIE, token, options);
  store.set(ADMIN_STASH_EXP_COOKIE, String(expiresAt), options);
  return true;
}

/** Token admin yang disimpan, atau null kalau tidak sedang menyamar. */
export async function readStashedAdminToken(): Promise<string | null> {
  const store = await cookies();
  return store.get(ADMIN_STASH_COOKIE)?.value ?? null;
}

/**
 * Mengembalikan token admin ke `fc_at` dan menghapus simpanannya. False kalau
 * simpanan tidak ada atau sudah kedaluwarsa; pemanggil lalu mengakhiri sesi.
 */
export async function restoreAdminSession(): Promise<boolean> {
  const store = await cookies();
  const token = store.get(ADMIN_STASH_COOKIE)?.value;
  const expiresIn = secondsLeft(store.get(ADMIN_STASH_EXP_COOKIE)?.value);

  store.delete(ADMIN_STASH_COOKIE);
  store.delete(ADMIN_STASH_EXP_COOKIE);

  if (!token || expiresIn <= 0) return false;

  await writeSession({ accessToken: token, expiresIn });
  return true;
}

/** Token mentah, atau null kalau tidak ada sesi. Hanya untuk server. */
export async function readAccessToken(): Promise<string | null> {
  const store = await cookies();
  return store.get(ACCESS_TOKEN_COOKIE)?.value ?? null;
}

export { ACCESS_TOKEN_COOKIE, REFRESH_HINT_COOKIE };
