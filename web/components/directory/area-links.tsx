import Link from "next/link";

export type AreaLink = { href: string; label: string; total: number };

/** Tautan yang langsung terlihat; sisanya di balik "Lihat semua", tetap ada di HTML untuk perayap. */
const VISIBLE = 12;

/** Tautan ke halaman per kota atau per kategori, dengan jumlah entitasnya. */
export function AreaLinks({ title, links }: { title: string; links: AreaLink[] }) {
  if (links.length === 0) return null;
  const rest = links.slice(VISIBLE);

  return (
    <section className="mx-auto max-w-[1280px] px-16 pb-12 max-[900px]:px-6 max-[900px]:pb-10">
      <h2 className="text-[22px] font-bold tracking-[-0.4px] text-fc-ink">{title}</h2>
      <LinkGrid links={links.slice(0, VISIBLE)} className="mt-3" />
      {rest.length > 0 && (
        <details className="group">
          <summary className="inline-flex min-h-11 cursor-pointer list-none items-center text-fc-body font-semibold text-fc-primary hover:underline group-open:hidden [&::-webkit-details-marker]:hidden">
            Lihat {rest.length} lainnya
          </summary>
          <LinkGrid links={rest} />
        </details>
      )}
    </section>
  );
}

function LinkGrid({ links, className = "" }: { links: AreaLink[]; className?: string }) {
  return (
    <ul className={`grid grid-cols-[repeat(auto-fill,minmax(260px,1fr))] gap-x-8 ${className}`}>
      {links.map((link) => (
        <li key={link.href} className="border-b border-fc-line">
          <Link
            href={link.href}
            prefetch={false}
            className="flex min-h-12 items-center justify-between gap-4 text-fc-body text-fc-ink hover:text-fc-primary"
          >
            {link.label}
            <span className="text-fc-body-sm text-fc-muted tabular-nums">{link.total}</span>
          </Link>
        </li>
      ))}
    </ul>
  );
}
