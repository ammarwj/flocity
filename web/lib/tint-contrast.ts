/**
 * Kategori bersifat dinamis (PRD §5.2) — admin bisa menambah kategori baru
 * dengan tint apa pun lewat dashboard, tanpa deploy. Teks di atas tint
 * tidak boleh ditentukan dengan mengecek slug kategori tertentu (itu
 * hardcode terselubung, sama kelas pelanggaran dengan `if (plan.name ===
 * 'premium')` di CLAUDE.md "Paket & batas fitur") — harus dihitung dari
 * kecerahan warna tint itu sendiri.
 */

/**
 * Tint netral saat kategori tidak punya tint. Sejalan
 * `--color-fc-tint-default` di `app/globals.css` (skill design-system §1).
 * Nilainya digandakan di sini dengan sengaja: `style` inline tidak bisa
 * membaca custom property untuk dihitung luminance-nya di server.
 */
const TINT_DEFAULT = "#E3EDFA";

/**
 * `categories.tint` NULLABLE di migration, dan
 * `StoreCategoryRequest`/`UpdateCategoryRequest` mengizinkan admin
 * mengosongkannya — jadi `null` adalah data yang SAH, bukan anomali.
 *
 * Setiap pemakai `category.tint` memanggil ini lebih dulu. Sebelumnya
 * tidak ada, dan `textColorForTint(category.tint)` melempar "Cannot read
 * properties of null" saat Next.js memprerender beranda: `bun run build`
 * GAGAL total karena satu baris kategori tanpa tint. `tsc` hijau karena
 * type-nya salah menyebut `string` — ini error runtime, bukan error tipe,
 * pola yang sama dengan jebakan `"use server"` di CLAUDE.md.
 */
export function tintOrDefault(hex: string | null | undefined): string {
  return hex && hex.trim() !== "" ? hex : TINT_DEFAULT;
}

export function textColorForTint(hex: string | null | undefined): "#ffffff" | "#1B2A47" {
  const normalized = tintOrDefault(hex).replace("#", "");
  const r = parseInt(normalized.substring(0, 2), 16);
  const g = parseInt(normalized.substring(2, 4), 16);
  const b = parseInt(normalized.substring(4, 6), 16);

  // Tint yang tidak terbaca sebagai hex (admin mengetik "biru", atau hex
  // 3 digit) menghasilkan NaN, dan `NaN < 0.6` adalah `false` — teks ink
  // gelap di atas latar yang mungkin gelap. Jatuhkan ke default supaya
  // kontrasnya tetap dihitung dari warna yang benar-benar dirender.
  if (Number.isNaN(r) || Number.isNaN(g) || Number.isNaN(b)) {
    return textColorForTint(TINT_DEFAULT);
  }

  // Luminance relatif (WCAG) — tint gelap (seperti primary #004AAD) dapat
  // teks putih, tint pastel dapat teks ink gelap (skill design-system §1).
  const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
  return luminance < 0.6 ? "#ffffff" : "#1B2A47";
}
