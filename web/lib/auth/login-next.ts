/**
 * Tujuan `?next=` yang boleh dituju sesudah masuk: tautan undangan dan
 * halaman dashboard (tautan dari email). Daftar tertutup karena nilainya
 * datang dari URL, dan pengalihan ke tujuan bebas adalah alat phishing.
 */
const ALLOWED = [/^\/undangan\/[A-Za-z0-9]{64}$/, /^\/dashboard(\/[A-Za-z0-9-]+)+$/];

export function safeLoginNext(next: string | null): string | null {
  return next && ALLOWED.some((pattern) => pattern.test(next)) ? next : null;
}
