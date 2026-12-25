import { FilterBar, filterHref, FilterSegments } from "@/components/shell/filter-bar";

const PATH = "/admin/laporan-layanan";

/**
 * Filter status di `/admin/laporan-layanan`. Bawaannya "Menunggu", bukan
 * "Semua": itu yang perlu dibaca admin paling dulu. Karena URL tanpa
 * `status` berarti Menunggu, "Semua" butuh nilainya sendiri (`all`).
 */
const STATUSES = [
  { value: "pending", label: "Menunggu", param: undefined },
  { value: "resolved", label: "Selesai", param: "resolved" },
  { value: "rejected", label: "Ditolak", param: "rejected" },
  { value: "all", label: "Semua", param: "all" },
];

export function PublicServiceReportFilters({ status }: { status: string }) {
  return (
    <FilterBar>
      <FilterSegments
        label="Filter status laporan"
        value={status}
        options={STATUSES.map(({ value, label, param }) => ({ value, label, href: filterHref(PATH, { status: param }) }))}
      />
    </FilterBar>
  );
}
