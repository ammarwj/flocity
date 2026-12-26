/** Alamat yang diketik orang menjadi `href`, atau `null` kalau bukan alamat web/email. */
export function toHref(input: string): string | null {
  const value = input.trim();
  if (!value || /\s/.test(value)) return null;
  if (/^[^@/:]+@[^@/:]+\.[^@/:]+$/.test(value)) return `mailto:${value}`;
  if (/^(mailto|tel):.+/i.test(value)) return value;

  try {
    const url = new URL(/^https?:\/\//i.test(value) ? value : `https://${value}`);
    return url.hostname.includes(".") && !url.username ? url.href : null;
  } catch {
    return null;
  }
}
