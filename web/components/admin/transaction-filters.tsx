import { FilterBar, FilterClear, filterHref, FilterSearch } from "@/components/shell/filter-bar";
import { FilterSelect } from "@/components/shell/filter-select";
import { INVOICE_STATUS_LABELS } from "@/components/dashboard/invoice-status-badge";

const PATH = "/admin/transaksi";

const STATUSES = [
  { value: "", label: "Semua status" },
  ...Object.entries(INVOICE_STATUS_LABELS).map(([value, label]) => ({ value, label })),
];

/** Filter `/admin/transaksi`: pencarian order id / transaction id + status (terlalu banyak untuk segmen). */
export function TransactionFilters({ status, q }: { status: string; q: string }) {
  return (
    <FilterBar>
      <FilterSearch
        action={PATH}
        query={q}
        hidden={{ status }}
        label="Cari order id atau transaction id"
        placeholder="Order id atau ID trx"
      />
      <FilterSelect
        label="Filter status"
        value={status}
        options={STATUSES.map((item) => ({ ...item, href: filterHref(PATH, { status: item.value, q }) }))}
      />
      {(status || q) && <FilterClear href={PATH} />}
    </FilterBar>
  );
}
