import type { PublicPlan } from "@/lib/api/types";

export type PlanUpgrade = { name: string; limit: number; priceMonthly: number };

/**
 * Paket berbayar termurah yang batas `featureKey`-nya di atas batas sekarang.
 * Hanya untuk ajakan; yang memutuskan boleh atau tidak tetap API.
 *
 * `requires`: feature key on/off yang juga harus menyala (mis. `catalog`
 * untuk `catalog_max_items`), karena API memeriksa keduanya.
 */
export function cheapestUpgrade(
  plans: PublicPlan[],
  featureKey: string,
  currentLimit: number,
  requires?: string
): PlanUpgrade | null {
  return (
    plans
      .filter((plan) => !requires || plan.features.some((f) => f.key === requires && f.enabled))
      .map((plan) => ({
        name: plan.name,
        limit: Number(plan.features.find((f) => f.key === featureKey && f.enabled)?.value ?? 0),
        priceMonthly: plan.price_monthly,
      }))
      .filter((plan) => plan.limit > currentLimit && plan.priceMonthly > 0)
      .sort((a, b) => a.priceMonthly - b.priceMonthly)[0] ?? null
  );
}
