const ENTITIES: Record<string, string> = { amp: "&", lt: "<", gt: ">", quot: '"', "#39": "'", "#039": "'", nbsp: " " };

/**
 * Teks satu baris dari HTML yang sudah disanitasi server, untuk cuplikan dan
 * meta description. Hasilnya TEKS, bukan HTML yang aman untuk disisipkan.
 */
export function htmlToText(html: string): string {
  return html
    .replace(/<\/?(p|h[1-6]|li|ul|ol|br|blockquote)\b[^>]*>/gi, " ")
    .replace(/<[^>]*>/g, "")
    .replace(/&(#?\w+);/g, (match, name: string) => ENTITIES[name] ?? match)
    .replace(/\s+/g, " ")
    .trim();
}
