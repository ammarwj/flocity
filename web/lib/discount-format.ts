import type { AdminDiscountCode, DiscountType } from "@/lib/api/admin-types";
import { formatRupiah } from "@/lib/utils";

/** "10%" atau "Rp50.000". Tanpa `server-only`: dipakai server dan form client. */
export function discountValueLabel(type: DiscountType, value: number): string {
  return type === "percent" ? `${value}%` : formatRupiah(value);
}

export function discountScopeLabel(code: Pick<AdminDiscountCode, "plans" | "billing_period">): string {
  const plans = code.plans.length === 0 ? "Semua paket" : code.plans.map((plan) => plan.name).join(", ");
  if (code.billing_period === null) return plans;
  return `${plans}, ${code.billing_period === "yearly" ? "tahunan" : "bulanan"} saja`;
}

export const DISCOUNT_TYPE_OPTIONS: { value: DiscountType; label: string }[] = [
  { value: "percent", label: "Persentase" },
  { value: "amount", label: "Nominal rupiah" },
];

export const DISCOUNT_PERIOD_OPTIONS: { value: "all" | "monthly" | "yearly"; label: string }[] = [
  { value: "all", label: "Bulanan dan tahunan" },
  { value: "monthly", label: "Bulanan saja" },
  { value: "yearly", label: "Tahunan saja" },
];

export const DISCOUNT_STATE_LABEL: Record<AdminDiscountCode["state"], string> = {
  active: "Bisa dipakai",
  inactive: "Dimatikan",
  scheduled: "Belum mulai",
  ended: "Berakhir",
  exhausted: "Kuota habis",
};
