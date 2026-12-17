import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import type { AdminAdvertisementStats } from "@/lib/api/admin-types";

function formatDay(value: string): string {
  return new Intl.DateTimeFormat("id-ID", {
    day: "numeric",
    month: "short",
    year: "numeric",
    timeZone: "UTC",
  }).format(new Date(`${value}T00:00:00Z`));
}

/**
 * Statistik harian iklan dari `advertisement_stats` — server component
 * murni. Nol dicetak "0": hari tanpa impresi tidak disembunyikan, supaya
 * jumlah baris tidak berubah-ubah tiap kali dibuka. Hari tanpa baris di
 * database memang tidak dikirim API, jadi tabel hanya memuat hari yang
 * pernah mencatat sesuatu; total di atasnya selalu tampil.
 */
export function AdvertisementStats({ stats }: { stats: AdminAdvertisementStats }) {
  return (
    <section aria-labelledby="statistik-heading" className="flex flex-col gap-4 rounded-card bg-fc-surface p-6 shadow-fc-card">
      <div>
        <h2 id="statistik-heading" className="text-fc-h3-card font-semibold text-fc-ink">
          Statistik
        </h2>
        <p className="mt-1 text-fc-body-sm text-fc-muted">
          {formatDay(stats.from)} sampai {formatDay(stats.to)}. Impresi dicatat saat separuh banner
          terlihat; klik hanya dihitung selama masa tayang.
        </p>
      </div>

      <dl className="grid grid-cols-2 gap-4">
        <div>
          <dt className="text-fc-body-sm text-fc-muted">Impresi</dt>
          <dd className="mt-1 text-fc-stat font-extrabold tabular-nums text-fc-ink">
            {stats.totals.impressions}
          </dd>
        </div>
        <div>
          <dt className="text-fc-body-sm text-fc-muted">Klik</dt>
          <dd className="mt-1 text-fc-stat font-extrabold tabular-nums text-fc-ink">
            {stats.totals.clicks}
          </dd>
        </div>
      </dl>

      {stats.days.length === 0 ? (
        <p className="rounded-float bg-fc-bg px-4 py-3 text-fc-body-sm text-fc-muted">
          Belum ada impresi atau klik tercatat pada rentang ini.
        </p>
      ) : (
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Tanggal</TableHead>
              <TableHead className="text-right">Impresi</TableHead>
              <TableHead className="text-right">Klik</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {[...stats.days].reverse().map((day) => (
              <TableRow key={day.date}>
                <TableCell>{formatDay(day.date)}</TableCell>
                <TableCell className="text-right tabular-nums">{day.impressions}</TableCell>
                <TableCell className="text-right tabular-nums">{day.clicks}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      )}
    </section>
  );
}
