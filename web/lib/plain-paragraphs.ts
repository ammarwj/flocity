/** Teks biasa menjadi paragraf: baris kosong memisahkan, ganti baris tunggal dipertahankan. */
export function plainParagraphs(text: string): string[] {
  return text
    .replace(/\r\n?/g, "\n")
    .split(/\n[^\S\n]*\n/)
    .map((paragraph) => paragraph.trim())
    .filter(Boolean);
}
