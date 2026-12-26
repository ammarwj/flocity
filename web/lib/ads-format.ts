import type { AdPlacement, AdStatus, AdminAdvertisement } from "@/lib/api/admin-types";
import { DISPLAY_TIME_ZONE } from "@/lib/utils";

/**
 * Format & pemetaan tampilan iklan admin. Tanpa `server-only` — dipakai
 * server component dan form client.
 *
 * Jadwal iklan ditulis dan ditampilkan dalam WIB (UTC+7), dicetak
 * eksplisit di label formulir: server Next.js di VPS biasanya UTC, dan
 * "berakhir 17 Januari 00.00" yang bergeser 7 jam adalah iklan yang
 * berhenti di jam yang bukan dimaksud admin.
 */

export const PLACEMENT_LABEL: Record<AdPlacement, string> = {
  home: "Beranda",
  directory: "Direktori",
  profile: "Profil entitas",
};

export const PLACEMENT_OPTIONS: { value: AdPlacement; label: string }[] = [
  { value: "home", label: PLACEMENT_LABEL.home },
  { value: "directory", label: PLACEMENT_LABEL.directory },
  { value: "profile", label: PLACEMENT_LABEL.profile },
];

const WIB_OFFSET_MS = 7 * 60 * 60 * 1000;

/** ISO dari API → nilai `<input type="datetime-local">` dalam WIB ("2026-12-17T08:30"). */
export function toWibInput(iso: string): string {
  return new Date(new Date(iso).getTime() + WIB_OFFSET_MS).toISOString().slice(0, 16);
}

/** Nilai `datetime-local` (dianggap WIB) → ISO dengan offset eksplisit untuk API. */
export function fromWibInput(value: string): string {
  return `${value}:00+07:00`;
}

export function formatWib(iso: string): string {
  return `${new Intl.DateTimeFormat("id-ID", {
    day: "numeric",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
    timeZone: DISPLAY_TIME_ZONE,
    hourCycle: "h23",
  }).format(new Date(iso))} WIB`;
}

export type AdStateTone = "ok" | "default" | "outline" | "sponsor";

/**
 * Kalimat keadaan iklan dari FLAG API (`is_live`, `schedule_phase`,
 * `status`). Tidak ada perhitungan tanggal di sini: "sedang tayang"
 * adalah `is_live`, titik. Cabang lain hanya menamai kombinasi yang
 * membuat iklan TIDAK tayang, supaya admin tahu kenapa.
 */
export function adState(
  ad: Pick<AdminAdvertisement, "is_live" | "schedule_phase" | "status" | "owner_entity">
): {
  label: string;
  tone: AdStateTone;
} {
  if (ad.is_live) return { label: "Tayang", tone: "ok" };
  const status: AdStatus = ad.status;
  if (status === "rejected") return { label: "Ditolak", tone: "outline" };
  if (status === "draft" && ad.owner_entity) return { label: "Menunggu persetujuan", tone: "sponsor" };
  if (status === "draft") return { label: "Draft, belum disetujui", tone: "outline" };
  if (status === "paused") return { label: "Dijeda", tone: "outline" };
  if (ad.schedule_phase === "scheduled") return { label: "Terjadwal", tone: "default" };
  if (ad.schedule_phase === "ended") return { label: "Masa tayang selesai", tone: "outline" };
  return { label: "Tidak tayang", tone: "outline" };
}
