/**
 * Kategori bersifat dinamis (PRD §5.2) — admin bisa menambah kategori baru
 * dengan tint apa pun lewat dashboard, tanpa deploy. Teks di atas tint
 * tidak boleh ditentukan dengan mengecek slug kategori tertentu (itu
 * hardcode terselubung, sama kelas pelanggaran dengan `if (plan.name ===
 * 'premium')` di CLAUDE.md "Paket & batas fitur") — harus dihitung dari
 * kecerahan warna tint itu sendiri.
 */
export function textColorForTint(hex: string): "#ffffff" | "#1B2A47" {
  const normalized = hex.replace("#", "");
  const r = parseInt(normalized.substring(0, 2), 16);
  const g = parseInt(normalized.substring(2, 4), 16);
  const b = parseInt(normalized.substring(4, 6), 16);

  // Luminance relatif (WCAG) — tint gelap (seperti primary #004AAD) dapat
  // teks putih, tint pastel dapat teks ink gelap (skill design-system §1).
  const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
  return luminance < 0.6 ? "#ffffff" : "#1B2A47";
}
