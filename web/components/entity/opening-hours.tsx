import { ChevronDown, Clock } from "lucide-react";
import type { PublicOpeningHours } from "@/lib/api/types";
import { operatingHoursRows } from "@/lib/layanan-format";
import { statusDetail } from "@/lib/opening-hours";

/**
 * Jam buka di panel kontak: satu baris jawaban ("Buka sekarang"), jadwal
 * seminggu di dalam `<details>` asli. Status dihitung API menurut zona waktu
 * entitas; null = lokasinya belum diisi, jadi jadwalnya langsung terbuka.
 */
export function OpeningHours({ opening }: { opening: PublicOpeningHours }) {
  const { hours, status, timezone_label: zone } = opening;
  const alwaysOpen = Boolean(hours.always_open);
  const summary = status ? (
    <>
      <span className={status.is_open ? "font-semibold text-fc-ok-ink" : "font-semibold text-fc-ink"}>
        {status.is_open ? "Buka sekarang" : "Tutup"}
      </span>
      <span className="block text-fc-body-sm text-fc-muted">{statusDetail(status, zone)}</span>
    </>
  ) : (
    <span className="font-medium text-fc-ink">{alwaysOpen ? "Buka 24 jam" : "Jam buka"}</span>
  );

  const icon = <Clock className="mt-0.5 size-4.5 shrink-0 text-fc-muted" aria-hidden />;
  if (alwaysOpen) {
    return (
      <div className="flex min-h-11 gap-3 py-2 text-fc-body">
        {icon}
        <div>{summary}</div>
      </div>
    );
  }

  return (
    <details className="group/hours" open={!status}>
      <summary className="flex min-h-11 cursor-pointer list-none gap-3 py-2 text-fc-body [&::-webkit-details-marker]:hidden">
        {icon}
        <span className="flex-1">{summary}</span>
        <ChevronDown
          className="mt-0.5 size-4.5 shrink-0 text-fc-muted transition-transform group-open/hours:rotate-180 motion-reduce:transition-none"
          aria-hidden
        />
        <span className="sr-only">Lihat jam buka seminggu</span>
      </summary>
      <dl className="flex flex-col gap-1.5 pt-1 pb-3 pl-7.5 text-fc-body-sm text-fc-ink-soft">
        {operatingHoursRows(hours).map((row) => (
          <div key={row.label} className="flex justify-between gap-4">
            <dt>{row.label}</dt>
            <dd className="tabular-nums">{row.text}</dd>
          </div>
        ))}
      </dl>
    </details>
  );
}
