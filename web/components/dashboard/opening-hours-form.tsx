"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { FieldError } from "@/components/ui/field-error";
import { Input } from "@/components/ui/input";
import { Switch } from "@/components/ui/switch";
import type { EntityDashboard, OperatingHours, Weekday } from "@/lib/api/types";
import { dayLabel, WEEKDAYS } from "@/lib/opening-hours";

type Row = { open: boolean; from: string; to: string };
type Week = Record<Weekday, Row>;

/** Jam awal saat sebuah hari baru dinyalakan. */
const DEFAULT_ROW = { from: "08:00", to: "17:00" };

function toWeek(hours: OperatingHours | null | undefined): Week {
  return Object.fromEntries(
    WEEKDAYS.map(({ key }) => {
      const slot = hours?.[key];
      return [key, slot ? { open: true, from: slot.open, to: slot.close } : { open: false, ...DEFAULT_ROW }];
    })
  ) as Week;
}

/** Jam buka untuk semua paket. Semua hari mati = jam buka tidak tampil. */
export function OpeningHoursForm({ entity }: { entity: EntityDashboard }) {
  const router = useRouter();
  const [always, setAlways] = useState(Boolean(entity.operating_hours?.always_open));
  const [week, setWeek] = useState(() => toWeek(entity.operating_hours));
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [pending, setPending] = useState(false);

  const firstOpen = WEEKDAYS.find(({ key }) => week[key].open)?.key;

  function change(day: Weekday, patch: Partial<Row>) {
    setWeek((current) => ({ ...current, [day]: { ...current[day], ...patch } }));
  }

  function toggle(day: Weekday, open: boolean) {
    // Hari baru meniru hari buka pertama: kebanyakan usaha jamnya sama.
    const source = firstOpen && week[firstOpen];
    change(day, open && source ? { open, from: source.from, to: source.to } : { open });
  }

  async function save(event: FormEvent) {
    event.preventDefault();
    setPending(true);
    const operating_hours = always
      ? { always_open: true }
      : Object.fromEntries(
          WEEKDAYS.map(({ key }) => [key, week[key].open ? { open: week[key].from, close: week[key].to } : null])
        );
    try {
      const res = await fetch(`/api/entities/${entity.id}/hours`, {
        method: "PUT",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ operating_hours }),
      });
      const payload = (await res.json()) as { ok: boolean; message?: string; errors?: Record<string, string[]> };
      setErrors(payload.errors ?? {});
      if (payload.ok) {
        toast.success("Tersimpan");
        router.refresh();
      } else if (!payload.errors) {
        toast.error(payload.message ?? "Gagal menyimpan jam buka.");
      }
    } catch {
      toast.error("Tidak tersambung. Periksa koneksi, lalu coba lagi.");
    } finally {
      setPending(false);
    }
  }

  /** Satu pesan per hari, dari kunci `operating_hours.mon`, `.mon.open`, `.mon.close`. */
  function errorFor(day: Weekday): string[] | undefined {
    const key = Object.keys(errors).find((name) => name.startsWith(`operating_hours.${day}`));
    return key ? errors[key].slice(0, 1) : undefined;
  }

  return (
    <section
      aria-labelledby="opening-hours-heading"
      className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5"
    >
      <h2 id="opening-hours-heading" className="text-fc-h3-card font-semibold text-fc-ink">
        Jam buka
      </h2>
      <p className="mt-1 max-w-[70ch] text-fc-body-sm text-fc-muted">
        {entity.timezone_label ? (
          <>Profil menampilkan keterangan &quot;Buka sekarang&quot; menurut waktu {entity.timezone_label}.</>
        ) : (
          <>
            Isi{" "}
            <Link href={`/dashboard/entitas/${entity.id}/lokasi`} className="font-medium text-fc-primary underline">
              provinsi di Lokasi
            </Link>{" "}
            supaya keterangan &quot;Buka sekarang&quot; bisa tampil.
          </>
        )}
      </p>

      <form onSubmit={save} noValidate className="mt-5">
        <label className="flex min-h-11 w-fit cursor-pointer items-center gap-3 text-fc-body font-medium text-fc-ink">
          <Switch checked={always} onCheckedChange={setAlways} />
          Buka 24 jam setiap hari
        </label>

        {!always && (
          <ul className="mt-2 max-w-[560px] border-t border-fc-line">
            {WEEKDAYS.map(({ key, label }) => {
              const row = week[key];
              const message = errorFor(key);
              return (
                <li key={key} className="border-b border-fc-line py-2.5">
                  <div className="flex min-h-13 flex-wrap items-center gap-x-6 gap-y-2">
                    <label className="flex min-h-11 w-36 cursor-pointer items-center gap-3 text-fc-body text-fc-ink">
                      <Switch checked={row.open} onCheckedChange={(open) => toggle(key, open)} />
                      {label}
                    </label>
                    {row.open ? (
                      <div className="flex min-w-0 flex-1 basis-64 items-center gap-2.5">
                        <Input
                          type="time"
                          className="max-sm:px-3"
                          value={row.from}
                          onChange={(event) => change(key, { from: event.target.value })}
                          aria-label={`${label}, jam buka`}
                          aria-invalid={Boolean(message)}
                        />
                        <span className="text-fc-body-sm text-fc-muted">sampai</span>
                        <Input
                          type="time"
                          className="max-sm:px-3"
                          value={row.to}
                          onChange={(event) => change(key, { to: event.target.value })}
                          aria-label={`${label}, jam tutup`}
                          aria-invalid={Boolean(message)}
                        />
                      </div>
                    ) : (
                      <span className="text-fc-body-sm text-fc-muted">Tutup</span>
                    )}
                  </div>
                  <FieldError messages={message} />
                </li>
              );
            })}
          </ul>
        )}

        <div className="mt-6 flex flex-wrap gap-3">
          <Button type="submit" disabled={pending}>
            {pending ? "Menyimpan..." : "Simpan jam buka"}
          </Button>
          {!always && firstOpen && (
            <Button
              type="button"
              variant="outline"
              onClick={() =>
                setWeek(Object.fromEntries(WEEKDAYS.map(({ key }) => [key, { ...week[firstOpen] }])) as Week)
              }
            >
              Samakan semua hari dengan {dayLabel(firstOpen)}
            </Button>
          )}
        </div>
      </form>
    </section>
  );
}
