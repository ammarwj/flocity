import { FilterBar, FilterClear, filterHref, FilterSegments } from "@/components/shell/filter-bar";
import { FilterSelect } from "@/components/shell/filter-select";
import type { PublicServiceCategory } from "@/lib/api/types";

const PATH = "/admin/layanan";

const STATUSES = [
  { value: "", label: "Semua" },
  { value: "1", label: "Terbit" },
  { value: "0", label: "Draf" },
];

/**
 * Filter status + kategori di `/admin/layanan`. TIDAK ADA filter
 * "perlu verifikasi ulang" di sini: itu ADALAH urutan baris bawaan
 * `GET /api/admin/public-services` (`ORDER BY last_verified_at ASC NULLS
 * FIRST`, docs/phase3-progress.md §0.10). Menambah toggle untuk urutan yang
 * server sudah tetapkan akan jadi dua pembaca satu aturan.
 */
export function PublicServiceFilters({
  published,
  category,
  categories,
}: {
  published: string;
  category: string;
  categories: PublicServiceCategory[];
}) {
  return (
    <FilterBar>
      <FilterSegments
        label="Filter status"
        value={published}
        options={STATUSES.map((item) => ({ ...item, href: filterHref(PATH, { published: item.value, category }) }))}
      />
      <FilterSelect
        label="Filter kategori"
        value={category}
        options={[
          { value: "", label: "Semua kategori", href: filterHref(PATH, { published }) },
          ...categories.map((item) => ({
            value: item.slug,
            label: item.name,
            href: filterHref(PATH, { published, category: item.slug }),
          })),
        ]}
      />
      {(published || category) && <FilterClear href={PATH} />}
    </FilterBar>
  );
}
