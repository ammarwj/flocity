import "server-only";

/**
 * Penjawab tunggal "apakah permintaan ini datang dari web kita sendiri".
 *
 * Dipanggil di **setiap** Route Handler yang mengubah keadaan
 * (`app/api/**`), sebagai lapis kedua di belakang `SameSite=Lax`.
 *
 * Kenapa butuh lapis kedua padahal Lax sudah ada (temuan audit keamanan
 * 2026-12-09):
 *
 * - Lax memblokir cookie pada POST lintas-situs, jadi POST paksa dari
 *   situs penyerang memang tidak membawa `fc_at`. Itu benar hari ini —
 *   dan hanya selama **semua** handler tetap POST. Satu handler GET yang
 *   mengubah keadaan, ditambahkan nanti tanpa sadar, langsung bisa
 *   dipicu lewat navigasi tingkat atas: Lax tetap mengirim cookie di
 *   sana.
 * - `flocity.id` dan `api.flocity.id` adalah **same-site**. Subdomain
 *   mana pun yang kompromi — termasuk yang belum ada hari ini — melewati
 *   `SameSite` sepenuhnya. Pemeriksaan Origin tidak peduli same-site, ia
 *   membandingkan origin persis.
 *
 * Dibandingkan dengan `NEXT_PUBLIC_WEB_BASE_URL`, bukan dengan header
 * `Host` milik permintaan itu sendiri — `Host` berasal dari penyerang
 * dan membandingkan sesuatu dengan dirinya sendiri tidak membuktikan
 * apa pun.
 */

function expectedOrigin(): string {
  const base = process.env.NEXT_PUBLIC_WEB_BASE_URL;
  if (!base) {
    throw new Error("NEXT_PUBLIC_WEB_BASE_URL belum di-set — lihat web/.env.example.");
  }
  return new URL(base).origin;
}

/**
 * `true` kalau permintaan boleh diproses.
 *
 * `Origin` yang **hilang** ditolak, bukan diloloskan. Browser selalu
 * mengirimnya pada `fetch` POST, jadi ketiadaannya berarti permintaan itu
 * bukan dari halaman kita — dan "kalau tidak ada header, anggap aman"
 * adalah cara pemeriksaan CSRF biasanya dilewati.
 */
export function isSameOrigin(request: Request): boolean {
  const origin = request.headers.get("Origin");
  if (!origin) return false;
  return origin === expectedOrigin();
}
