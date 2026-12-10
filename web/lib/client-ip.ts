import "server-only";

/**
 * IP klien SUNGGUHAN untuk diteruskan ke API lewat header
 * `X-Forwarded-For` (audit `security` Phase 3, temuan 2;
 * `api/bootstrap/app.php` → `trustProxies(headers: ... HEADER_X_FORWARDED_FOR
 * | HEADER_X_FORWARDED_HOST | HEADER_X_FORWARDED_PORT | HEADER_X_FORWARDED_PROTO)`,
 * `TRUSTED_PROXIES` di `api/.env`).
 *
 * Tanpa ini, setiap limiter per-IP di API (`auth-login`, `auth-password-forgot`,
 * `public-services-search`, `public-services-reports`, dkk —
 * `api/app/Providers/AppServiceProvider.php`, semuanya `Limit::by($request->ip())`)
 * HANYA PERNAH melihat IP proses Next.js sendiri, karena `fetch()` dari
 * server Next ke API adalah koneksi BARU yang tidak otomatis membawa IP
 * pengunjung asli. Akibatnya limiter itu jadi EFEKTIF GLOBAL: satu
 * pengunjung memakai limit, SEMUA pengunjung lain lewat web ikut 429 —
 * dibuktikan `security` lewat web yang benar-benar di-build (8 pencarian
 * anonim mematikan login untuk semua orang).
 *
 * `X-Real-IP` dibaca LEBIH DULU, bukan `X-Forwarded-For` mentah —
 * `deploy/nginx` (snippet proxy bersama dua host) menulis
 * `X-Real-IP: $remote_addr` (selalu alamat SOKET yang benar-benar
 * terhubung ke nginx kita, tidak bisa dipalsukan lewat header apa pun
 * yang dikirim klien) sementara `X-Forwarded-For` ditulis
 * `$proxy_add_x_forwarded_for` — ia MENAMBAHKAN `$remote_addr` ke
 * header `X-Forwarded-For` apa pun yang SUDAH dikirim klien, jadi entri
 * paling KIRI bisa saja string yang ditulis penyerang sendiri. Fallback
 * ke entri TERAKHIR (bukan pertama) hanya dipakai kalau `X-Real-IP`
 * tidak ada — tetap entri yang ditambahkan nginx KITA, bukan yang
 * dikirim klien.
 *
 * `null` di development (`bun run dev`/`start` tanpa nginx di depannya,
 * CLAUDE.md "ini satu-satunya alasan konfigurasi dev berbeda dari
 * production") — pemanggil TIDAK mengirim header `X-Forwarded-For`
 * kalau ini `null`, dan API jatuh ke IP koneksi langsung (benar untuk
 * dev, `TRUSTED_PROXIES=*` di sana).
 */
export function extractClientIp(headerStore: { get(name: string): string | null }): string | null {
  const realIp = headerStore.get("x-real-ip");
  if (realIp?.trim()) return realIp.trim();

  const forwardedFor = headerStore.get("x-forwarded-for");
  if (forwardedFor) {
    const parts = forwardedFor
      .split(",")
      .map((part) => part.trim())
      .filter(Boolean);
    if (parts.length > 0) return parts[parts.length - 1];
  }

  return null;
}

/**
 * Dipakai di Server Component/Server Action/Route Handler yang TIDAK
 * memegang objek `Request` secara langsung (mis. `lib/api/public-services.ts`
 * dipanggil dari `app/layanan/page.tsx`) — `headers()` dari `next/headers`
 * membaca header permintaan yang sedang diproses.
 */
export async function getClientIp(): Promise<string | null> {
  const { headers } = await import("next/headers");
  const headerStore = await headers();
  return extractClientIp(headerStore);
}

/** Header tunggal untuk diselipkan ke `init.headers` fetch ke API — `{}` kalau IP tidak diketahui (dev). */
export function forwardedForHeader(ip: string | null): Record<string, string> {
  return ip ? { "X-Forwarded-For": ip } : {};
}
