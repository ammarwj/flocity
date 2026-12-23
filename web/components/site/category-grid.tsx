import { CategoryTile } from "@/components/site/category-tile";
import type { Category } from "@/lib/api/types";
import { findIcon } from "@/lib/icons";
import { textColorForTint, tintOrDefault } from "@/lib/tint-contrast";

/**
 * Grid kategori beranda — server component murni. Kategori dari
 * `GET /api/categories` (PRD §5.2, CLAUDE.md "kategori tidak hardcode"),
 * bukan dari `lib/temp-landing-data.ts` lagi. Tint dan ikon datang bersama
 * baris kategori di API (skill design-system §1), jadi kategori baru dari
 * admin langsung tampil lengkap tanpa deploy.
 *
 * Tile pertama (sort_order terendah) ditandai sebagai tile utama —
 * `span 2 / span 2` dan warna solid, mengikuti referensi/landing-page.html.
 * Kategori baru yang ditambah admin otomatis masuk sebagai tile biasa.
 *
 * Gerak (spring motion.dev saat hover/fokus/tekan) hidup di
 * `category-tile.tsx`, satu-satunya bagian client. Grid ini tetap server.
 */
export function CategoryGrid({ categories }: { categories: Category[] }) {
  if (categories.length === 0) return null;

  const [primary, ...rest] = categories;
  const lastSpan = lastTileSpan(rest.length);

  return (
    <div className="grid grid-cols-4 auto-rows-[150px] gap-[18px] max-[900px]:grid-cols-2 max-[900px]:auto-rows-[130px]">
      <GridTile category={primary} primary />
      {rest.map((category, index) => (
        <GridTile
          key={category.slug}
          category={category}
          spanClass={index === rest.length - 1 ? lastSpan : undefined}
        />
      ))}
    </div>
  );
}

/**
 * Jumlah kategori diatur admin, jadi baris terakhir bisa menyisakan satu
 * tile sendirian dengan sel kosong di sebelahnya (10 kategori: "Lainnya"
 * sendiri di baris keempat). Tile terakhir melebar mengisi sisa barisnya.
 *
 * Desktop: empat tile pertama sesudah tile utama mengisi blok 2 kolom di
 * sebelahnya, sisanya baris 4 kolom. Ponsel: tile utama selebar 2 kolom,
 * sisanya baris 2 kolom. Kelas ditulis utuh supaya terpindai Tailwind.
 */
function lastTileSpan(restCount: number): string | undefined {
  const desktopRemainder =
    restCount <= 4 ? restCount % 2 : (restCount - 4) % 4;
  const desktopWidth = restCount <= 4 ? 2 : 4;
  const desktopSpan = desktopRemainder === 0 ? 1 : desktopWidth - desktopRemainder + 1;
  const mobileSpan = restCount % 2 === 0 ? 1 : 2;

  if (desktopSpan === 1 && mobileSpan === 1) return undefined;

  const desktop = { 1: "col-span-1", 2: "col-span-2", 3: "col-span-3", 4: "col-span-4" }[desktopSpan];
  const mobile = mobileSpan === 2 ? "max-[900px]:col-span-2" : "max-[900px]:col-span-1";
  return `${desktop} ${mobile}`;
}

function GridTile({
  category,
  primary = false,
  spanClass,
}: {
  category: Category;
  primary?: boolean;
  spanClass?: string;
}) {
  const Icon = findIcon(category.icon);

  return (
    <CategoryTile
      href={`/direktori?category=${category.slug}`}
      className={`relative isolate flex items-end overflow-hidden rounded-card p-[26px] font-bold shadow-fc-tile max-[900px]:p-5 ${
        primary
          ? "col-span-2 row-span-2 text-[28px] max-[900px]:col-span-2 max-[900px]:row-span-1 max-[900px]:text-[22px]"
          : `text-fc-h3-card ${spanClass ?? ""}`
      }`}
      style={{
        backgroundColor: tintOrDefault(category.tint),
        color: textColorForTint(category.tint),
      }}
      // Ilustrasi garis tipis yang terpotong di pojok kanan atas, bukan
      // kotak ikon kecil: tile tetap dibaca lewat namanya, ikon hanya
      // memberi wajah. `strokeWidth` dalam satuan viewBox 24, dihitung
      // supaya garisnya ~2-3px pada ukuran tile (`absoluteStrokeWidth`
      // lucide menghitung dari prop `size`, bukan dari ukuran CSS, jadi
      // tidak bisa dipakai dengan ukuran responsif). Geraknya di
      // `category-tile.tsx`.
      iconClassName={`pointer-events-none absolute -z-10 ${
        primary
          ? "-top-10 -right-8 size-[300px] max-[900px]:-top-5 max-[900px]:-right-4 max-[900px]:size-[150px]"
          : "-top-5 -right-5 size-[124px] max-[900px]:-top-4 max-[900px]:-right-4 max-[900px]:size-[96px]"
      }`}
      icon={
        // eslint-disable-next-line react-hooks/static-components -- lihat `lib/icons.ts`: mencari komponen lucide yang sudah ada, bukan membuat komponen baru
        Icon ? <Icon className="size-full" strokeWidth={primary ? 0.3 : 0.45} /> : null
      }
    >
      <span className="relative leading-tight">{category.name}</span>
    </CategoryTile>
  );
}
