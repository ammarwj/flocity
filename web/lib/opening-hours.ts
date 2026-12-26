import type { OpeningStatus, OperatingHours, Weekday } from "@/lib/api/types";

export const WEEKDAYS: { key: Weekday; label: string }[] = [
  { key: "mon", label: "Senin" },
  { key: "tue", label: "Selasa" },
  { key: "wed", label: "Rabu" },
  { key: "thu", label: "Kamis" },
  { key: "fri", label: "Jumat" },
  { key: "sat", label: "Sabtu" },
  { key: "sun", label: "Minggu" },
];

export const dayLabel = (day: Weekday) => WEEKDAYS.find((item) => item.key === day)!.label;

/** "08:00" → "08.00", penulisan jam bahasa Indonesia. */
export const clock = (time: string) => time.replace(":", ".");

/** Keterangan di samping "Buka sekarang"/"Tutup". Status dihitung API. */
export function statusDetail(status: OpeningStatus, zone: string | null): string {
  const at = (time: string) => `pukul ${clock(time)}${zone ? ` ${zone}` : ""}`;

  if (status.is_open) return status.closes_at ? `Tutup ${at(status.closes_at)}` : "24 jam";

  const day =
    status.opens_in_days === 0
      ? ""
      : status.opens_in_days === 1
        ? "besok "
        : `${dayLabel(status.opens_on)} `;
  return `Buka ${day}${at(status.opens_at)}`;
}

const SCHEMA_DAYS: Record<Weekday, string> = {
  mon: "Monday",
  tue: "Tuesday",
  wed: "Wednesday",
  thu: "Thursday",
  fri: "Friday",
  sat: "Saturday",
  sun: "Sunday",
};

/** `openingHoursSpecification` schema.org untuk structured data profil. */
export function openingHoursSchema(hours: OperatingHours) {
  const spec = (dayOfWeek: string | string[], opens: string, closes: string) => ({
    "@type": "OpeningHoursSpecification",
    dayOfWeek,
    opens,
    closes,
  });
  if (hours.always_open) return [spec(Object.values(SCHEMA_DAYS), "00:00", "23:59")];

  return WEEKDAYS.flatMap(({ key }) => {
    const slot = hours[key];
    return slot ? [spec(SCHEMA_DAYS[key], slot.open, slot.close)] : [];
  });
}
