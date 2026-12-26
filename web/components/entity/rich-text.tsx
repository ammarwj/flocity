import { cn } from "@/lib/cn";

/** Gaya isi artikel dan sub halaman. Text editor memakai yang sama, jadi yang ditulis sama dengan yang tampil. */
export const RICH_TEXT_CLASS =
  "text-base leading-[1.7] text-fc-ink-soft [overflow-wrap:anywhere] [&_a]:text-fc-primary [&_a]:underline [&_blockquote]:border-l-2 [&_blockquote]:border-fc-line [&_blockquote]:pl-4 [&_blockquote]:text-fc-muted [&_h2]:mt-9 [&_h2]:text-[22px] [&_h2]:leading-snug [&_h2]:font-bold [&_h2]:tracking-[-0.3px] [&_h2]:text-fc-ink [&_h3]:mt-7 [&_h3]:text-fc-h3-card [&_h3]:font-semibold [&_h3]:text-fc-ink [&_h4]:mt-5 [&_h4]:font-semibold [&_h4]:text-fc-ink [&_li]:mt-1.5 [&_li]:pl-1 [&_li]:marker:text-fc-primary [&_li>p]:mt-0 [&_ol]:mt-4 [&_ol]:list-decimal [&_ol]:pl-5 [&_p]:mt-4 [&_ul]:mt-4 [&_ul]:list-disc [&_ul]:pl-5 [&>*:first-child]:mt-0";

/**
 * Merender HTML yang SUDAH disanitasi server saat ditulis
 * (`Purify::config('articles')`, daftar tag di `api/config/purify.php`).
 * Jangan dipakai untuk HTML dari sumber lain.
 */
export function RichText({ html, className }: { html: string; className?: string }) {
  return <div className={cn(RICH_TEXT_CLASS, className)} dangerouslySetInnerHTML={{ __html: html }} />;
}
