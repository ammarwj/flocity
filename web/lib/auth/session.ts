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
    throw new Error("NEXT_PUBLIC_WEB_BASE_URL belum di-set — lihat web/.env.example.");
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

/** Menghapus sesi. Dipanggil saat logout dan saat API membalas 401. */
export async function clearSession(): Promise<void> {
  const store = await cookies();
  store.delete(ACCESS_TOKEN_COOKIE);
  store.delete(REFRESH_HINT_COOKIE);
}

/** Token mentah, atau null kalau tidak ada sesi. Hanya untuk server. */
export async function readAccessToken(): Promise<string | null> {
  const store = await cookies();
  return store.get(ACCESS_TOKEN_COOKIE)?.value ?? null;
}

export { ACCESS_TOKEN_COOKIE, REFRESH_HINT_COOKIE };
