/**
 * Bagian tautan verifikasi email yang dibawa `/verifikasi-email?…`
 * (`AppServiceProvider::verifyEmailUrl()` di API). Web tidak memeriksa
 * keabsahan tanda tangan — itu pekerjaan API (`hasValidRelativeSignature`).
 * Yang diperiksa di sini hanya BENTUK: setiap bagian disisipkan ke path
 * API, jadi `id` berisi `../` atau `hash` berisi `/` tidak boleh lewat.
 *
 * Bentuk: `id` BIGINT, `hash` sha1 (40 hex), `expires` detik UNIX,
 * `signature` HMAC-SHA256 (64 hex).
 */
export type VerifyLink = { id: string; hash: string; expires: string; signature: string };

const PATTERNS: Record<keyof VerifyLink, RegExp> = {
  id: /^\d{1,20}$/,
  hash: /^[0-9a-f]{40}$/,
  expires: /^\d{1,12}$/,
  signature: /^[0-9a-f]{64}$/,
};

export function parseVerifyLink(input: Record<string, unknown>): VerifyLink | null {
  const link = {} as VerifyLink;
  for (const key of Object.keys(PATTERNS) as (keyof VerifyLink)[]) {
    const value = input[key];
    if (typeof value !== "string" || !PATTERNS[key].test(value)) return null;
    link[key] = value;
  }
  return link;
}

/** Path API yang ditandatangani, disusun kembali dari bagian-bagiannya. */
export function verifyApiPath(link: VerifyLink): string {
  const query = new URLSearchParams({ expires: link.expires, signature: link.signature });
  return `/api/auth/email/verify/${link.id}/${link.hash}?${query.toString()}`;
}
