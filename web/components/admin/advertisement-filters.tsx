import { FilterBar, FilterClear, filterHref } from "@/components/shell/filter-bar";
import { FilterSelect } from "@/components/shell/filter-select";
import { PLACEMENT_OPTIONS } from "@/lib/ads-format";

const PATH = "/admin/iklan";

const STATUSES = [
  { value: "", label: "Semua status" },
  { value: "review", label: "Menunggu persetujuan" },
  { value: "draft", label: "Draf" },
  { value: "active", label: "Disetujui tayang" },
  { value: "paused", label: "Dijeda" },
  { value: "rejected", label: "Ditolak" },
];

const PLACEMENTS = [{ value: "", label: "Semua tempat tayang" }, ...PLACEMENT_OPTIONS];

export function AdvertisementFilters({ status, placement }: { status: string; placement: string }) {
  return (
    <FilterBar>
      <FilterSelect
        label="Filter status"
        value={status}
        options={STATUSES.map((item) => ({ ...item, href: filterHref(PATH, { status: item.value, placement }) }))}
      />
      <FilterSelect
        label="Filter tempat tayang"
        value={placement}
        options={PLACEMENTS.map((item) => ({
          value: item.value,
          label: item.label,
          href: filterHref(PATH, { status, placement: item.value }),
        }))}
      />
      {(status || placement) && <FilterClear href={PATH} />}
    </FilterBar>
  );
}
