import Link from "next/link";
import type { PublicEntity } from "@/lib/api/types";
import { cn } from "@/lib/cn";

/**
 * Menu profil: "Profil" lalu sub halamannya, sama di keduanya. Tidak dirender
 * tanpa sub halaman (API mengosongkannya saat paket tidak mencakup).
 */
export function ProfileMenu({
  entity,
  current,
  className,
}: {
  entity: Pick<PublicEntity, "category" | "slug" | "pages">;
  /** Slug sub halaman yang sedang dibuka; kosong = profilnya sendiri. */
  current?: string;
  className?: string;
}) {
  const pages = entity.pages ?? [];
  if (pages.length === 0) return null;

  const base = `/${entity.category.slug}/${entity.slug}`;
  const items = [
    { href: base, title: "Profil", active: !current },
    ...pages.map((page) => ({
      href: `${base}/halaman/${page.slug}`,
      title: page.title,
      active: page.slug === current,
    })),
  ];

  return (
    <nav aria-label="Halaman profil" className={className}>
      <ul className="flex flex-wrap gap-x-7 gap-y-1">
        {items.map((item) => (
          <li key={item.href} className="min-w-0">
            <Link
              href={item.href}
              aria-current={item.active ? "page" : undefined}
              className={cn(
                "inline-flex min-h-11 items-center border-b-2 text-fc-body font-semibold [overflow-wrap:anywhere] transition-colors",
                item.active
                  ? "border-fc-primary text-fc-ink"
                  : "border-transparent text-fc-ink-soft hover:text-fc-primary"
              )}
            >
              {item.title}
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  );
}
