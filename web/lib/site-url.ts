/**
 * PENJAWAB TUNGGAL untuk "apa base URL web ini".
 *
 * Dipakai di tempat yang TIDAK bisa mengandalkan `metadataBase` Next.js:
 * structured data (JSON-LD), sitemap, dan robots — ketiganya menulis URL
 * sebagai string biasa, bukan lewat objek `Metadata`.
 *
 * Alasan keberadaannya: `https://flocity.id` sempat ter-hardcode di
 * empat tempat. Base URL yang ter-commit berarti staging menerbitkan
 * canonical, og:url, dan sitemap yang menunjuk production — crawler
 * mengindeks production dari halaman staging, dan itu baru terlihat
 * sesudah deploy. CLAUDE.md "Alamat & lingkungan": "`localhost` yang
 * ter-commit ke kode produksi adalah bug yang hanya muncul setelah
 * deploy", dan ini sisi lain dari bug yang sama.
 *
 * Melempar saat env tidak ada, bukan jatuh ke nilai default. Default
 * yang salah terbit sebagai URL yang salah di ribuan halaman tanpa
 * seorang pun menyadarinya; build yang gagal ketahuan dalam satu menit.
 */
export function siteUrl(path = ""): string {
  const base = process.env.NEXT_PUBLIC_WEB_BASE_URL;

  if (!base) {
    throw new Error(
      "NEXT_PUBLIC_WEB_BASE_URL belum di-set — lihat web/.env.example."
    );
  }

  const trimmedBase = base.replace(/\/+$/, "");

  if (path === "") return trimmedBase;

  return `${trimmedBase}/${path.replace(/^\/+/, "")}`;
}
