/**
 * Serialisasi JSON-LD yang AMAN ditanam lewat `dangerouslySetInnerHTML`
 * di dalam `<script type="application/ld+json">`.
 *
 * Audit `security` (Phase 3, penutup): `JSON.stringify` polos TIDAK
 * meng-escape `<` — nilai apa pun yang masuk ke objek JSON-LD (nama
 * layanan publik yang ditulis admin, nama/`short_description` entitas
 * yang ditulis PEMILIK ENTITAS sendiri lewat pendaftaran mandiri) bisa
 * menyisipkan `</script><img src=x onerror=...>` dan menutup tag
 * `<script>` lebih awal — XSS TERSIMPAN, bukan cuma di halaman ini:
 * origin `flocity.id` yang dibajak mematahkan `isSameOrigin` yang
 * jadi satu-satunya lapis CSRF project ini (`lib/auth/same-origin.ts`),
 * karena script yang berjalan DI origin kita lolos pemeriksaan itu.
 *
 * SATU helper, dipakai setiap halaman yang menanam JSON-LD — dua
 * tambalan terpisah di dua halaman berarti halaman ketiga nanti lupa.
 * `<`/`>`/`&` semuanya diganti escape unicode: JSON tetap sah (string
 * JSON boleh berisi escape `\uXXXX` di mana pun), dan browser tidak
 * pernah melihat karakter yang bisa membuka tag baru di dalam isi
 * `<script>`.
 */
export function safeJsonLd(data: unknown): string {
  return JSON.stringify(data)
    .replace(/</g, "\\u003c")
    .replace(/>/g, "\\u003e")
    .replace(/&/g, "\\u0026");
}
