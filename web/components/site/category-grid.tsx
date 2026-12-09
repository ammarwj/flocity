import Link from "next/link";
import type { Category } from "@/lib/api/types";
import { textColorForTint, tintOrDefault } from "@/lib/tint-contrast";

/**
 * Grid kategori beranda — server component murni. Kategori dari
 * `GET /api/categories` (PRD §5.2, CLAUDE.md "kategori tidak hardcode"),
 * bukan dari `lib/temp-landing-data.ts` lagi. Tint datang bersama baris
 * kategori di API (skill design-system §1).
 *
 * Tile pertama (sort_order terendah) ditandai sebagai tile utama —
 * `span 2 / span 2` dan warna solid, mengikuti referensi/landing-page.html.
 * Kategori baru yang ditambah admin otomatis masuk sebagai tile biasa.
 */
export function CategoryGrid({ categories }: { categories: Category[] }) {
  if (categories.length === 0) return null;

  const [primary, ...rest] = categories;

  return (
    <div
      className="grid grid-cols-4 auto-rows-[150px] gap-[18px] max-[900px]:grid-cols-2 max-[900px]:auto-rows-[130px]"
    >
      <CategoryTile category={primary} primary />
      {rest.map((category) => (
        <CategoryTile key={category.slug} category={category} />
      ))}
    </div>
  );
}

function CategoryTile({
  category,
  primary = false,
}: {
  category: Category;
  primary?: boolean;
}) {
  return (
    <Link
      href={`/direktori?category=${category.slug}`}
      className={`flex items-end rounded-card p-[26px] font-bold shadow-fc-tile transition-transform duration-200 hover:-translate-y-1 focus-visible:-translate-y-1 ${
        primary ? "col-span-2 row-span-2 text-[28px] max-[900px]:col-span-2 max-[900px]:row-span-1" : "text-fc-h3-card"
      }`}
      style={{
        backgroundColor: tintOrDefault(category.tint),
        color: textColorForTint(category.tint),
      }}
    >
      {category.name}
    </Link>
  );
}
