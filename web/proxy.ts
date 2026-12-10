import { NextResponse } from "next/server";
import type { NextRequest } from "next/server";

/**
 * Redirect slug lama layanan publik ke slug kanonik (docs/phase3-progress.md
 * §0.11) dengan status HTTP 308 SUNGGUHAN.
 *
 * KENAPA INI ADA, BUKAN `permanentRedirect()` DI DALAM PAGE SAJA: Next.js 16
 * Cache Components (`cacheComponents: true`, `next.config.ts`) membungkus
 * setiap halaman dinamis yang `await params`/fetch tanpa `generateStaticParams`
 * (route ini, dan `/[kategori]/[slug]` profil entitas) dalam Suspense
 * implisit. Status 200 dan header SUDAH terkirim begitu shell kosong mulai
 * di-stream — jauh sebelum kode halaman sempat memutuskan redirect
 * (docs Next.js: "Starting the stream sends the response headers and fixes
 * the status code"). Akibatnya `permanentRedirect()` di dalam
 * `app/layanan/[slug]/page.tsx` hanya menghasilkan navigasi SISI KLIEN lewat
 * RSC stream (HTTP tetap 200) — terbukti lewat `curl -I` saat verifikasi
 * Tahap 4, bukan diasumsikan.
 *
 * `proxy.ts` berjalan SEBELUM halaman dirender (Next.js: "Both run before the
 * page renders, so HTTP status codes are still available") — satu-satunya
 * tempat di app ini yang bisa menjawab redirect berbasis data dengan status
 * kode yang benar. `permanentRedirect()` di dalam page TETAP ada sebagai
 * jaring kedua (slug berubah di jendela waktu antara proxy dan render), tapi
 * proxy ini jalur utamanya.
 *
 * Tidak berlaku untuk `/layanan/darurat` — itu rute statis, bukan slug
 * layanan, dan diperiksa di sini sebelum memanggil API sama sekali supaya
 * halaman darurat tidak menanggung round-trip tambahan ini.
 *
 * Kalau API 404 (slug tidak dikenal sama sekali) atau tidak terjangkau,
 * proxy membiarkan permintaan lanjut ke halaman — halaman sendiri yang
 * memanggil `notFound()`. 404 "soft" (status 200 + `<meta robots noindex>`)
 * untuk kasus itu adalah keterbatasan yang SAMA dengan profil entitas
 * (`/[kategori]/[slug]`, sudah ada sejak Phase 1) — bukan regresi dari
 * pekerjaan Tahap 4, dan Next.js sendiri menganggap `noindex` sebagai
 * mitigasi resminya untuk pola ini.
 */
export const config = {
  matcher: "/layanan/:slug",
};

function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set — lihat web/.env.example.");
  }
  return baseUrl;
}

export async function proxy(request: NextRequest) {
  const match = request.nextUrl.pathname.match(/^\/layanan\/([^/]+)$/);
  const slug = match?.[1];

  if (!slug || slug === "darurat") {
    return NextResponse.next();
  }

  let apiResponse: Response;
  try {
    apiResponse = await fetch(`${getApiBaseUrl()}/api/public-services/${slug}`, {
      headers: { Accept: "application/json" },
    });
  } catch {
    // API tidak terjangkau — biarkan halaman menangani error-nya sendiri,
    // bukan menjatuhkan seluruh request di proxy.
    return NextResponse.next();
  }

  if (!apiResponse.ok) {
    return NextResponse.next();
  }

  const body = (await apiResponse.json()) as { data?: { canonical_slug?: string } };
  const canonicalSlug = body.data?.canonical_slug;

  if (canonicalSlug && canonicalSlug !== slug) {
    return NextResponse.redirect(new URL(`/layanan/${canonicalSlug}`, request.url), 308);
  }

  return NextResponse.next();
}
