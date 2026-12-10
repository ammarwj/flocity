import type { OperatingHours, PublicServiceRegion } from "@/lib/api/types";

/** "3 Desember 2026" — selalu dicetak, tidak pernah disembunyikan (docs/phase3-progress.md §0.10). */
export function formatVerifiedDate(iso: string): string {
  return new Intl.DateTimeFormat("id-ID", {
    day: "numeric",
    month: "long",
    year: "numeric",
  }).format(new Date(iso));
}

/** Gabungan wilayah dari yang paling spesifik, menyaring yang kosong. */
export function regionLabel(region: PublicServiceRegion): string {
  return [region.village?.name, region.district?.name, region.regency?.name, region.province?.name]
    .filter((part): part is string => Boolean(part))
    .join(", ");
}

/**
 * Tautan keluar ke aplikasi peta berbasis TEKS ALAMAT — keputusan user
 * 2026-12-10 (docs/phase3-progress.md Tahap 4). Nol SDK, nol API key,
 * nol koordinat: sekadar URL pencarian Google Maps dengan query alamat.
 * Pemanggil WAJIB memeriksa `address` tidak kosong sebelum memakai ini —
 * tautan arah ke string kosong mendarat di peta dunia.
 */
export function directionsHref(address: string): string {
  return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(address)}`;
}

const DAY_LABELS: Record<string, string> = {
  mon: "Senin",
  tue: "Selasa",
  wed: "Rabu",
  thu: "Kamis",
  fri: "Jumat",
  sat: "Sabtu",
  sun: "Minggu",
};

const DAY_ORDER = ["mon", "tue", "wed", "thu", "fri", "sat", "sun"] as const;

export type OperatingHoursRow = { label: string; text: string };

/**
 * Bentuk `operating_hours` yang bisa dibaca manusia. `always_open` di
 * luar aturan per-hari dan ditulis sebagai satu baris "Buka 24 jam" —
 * jam per hari di bawahnya ikut ditampilkan kalau admin tetap mengisinya
 * (keduanya tidak saling eksklusif di validasi server).
 */
export function operatingHoursRows(hours: OperatingHours | null): OperatingHoursRow[] {
  if (!hours) return [];

  const rows: OperatingHoursRow[] = [];
  if (hours.always_open) {
    rows.push({ label: "Setiap hari", text: "Buka 24 jam" });
  }

  for (const day of DAY_ORDER) {
    const slot = hours[day];
    if (slot === undefined) continue;
    rows.push({
      label: DAY_LABELS[day],
      text: slot ? `${slot.open} – ${slot.close}` : "Tutup",
    });
  }

  return rows;
}
