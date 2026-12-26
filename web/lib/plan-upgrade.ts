import type { CheckoutQuote, PublicPlan } from "@/lib/api/types";

export type PlanUpgrade = {
  slug: string;
  name: string;
  description: string | null;
  /** `null` = fitur nyala/mati, tanpa jumlah. */
  limit: number | null;
  priceMonthly: number;
};

/**
 * Semua paket berbayar yang batas `featureKey`-nya di atas batas sekarang,
 * termurah dulu. Hanya untuk ajakan; yang memutuskan boleh atau tidak tetap API.
 *
 * `requires`: feature key on/off yang juga harus menyala (mis. `catalog`
 * untuk `catalog_max_items`), karena API memeriksa keduanya.
 */
export function upgradePlans(
  plans: PublicPlan[],
  featureKey: string,
  currentLimit: number,
  requires?: string
): PlanUpgrade[] {
  return plans
    .filter((plan) => !requires || plan.features.some((f) => f.key === requires && f.enabled))
    .map((plan) => ({
      slug: plan.slug,
      name: plan.name,
      description: plan.description,
      limit: Number(plan.features.find((f) => f.key === featureKey && f.enabled)?.value ?? 0),
      priceMonthly: plan.price_monthly,
    }))
    .filter((plan) => plan.limit > currentLimit && plan.priceMonthly > 0)
    .sort((a, b) => a.priceMonthly - b.priceMonthly);
}

/** Paket berbayar yang menyalakan fitur nyala/mati, termurah dulu. */
export function plansWithFeature(plans: PublicPlan[], featureKey: string): PlanUpgrade[] {
  return plans
    .filter((plan) => plan.price_monthly > 0 && plan.features.some((f) => f.key === featureKey && f.enabled))
    .map((plan) => ({
      slug: plan.slug,
      name: plan.name,
      description: plan.description,
      limit: null,
      priceMonthly: plan.price_monthly,
    }))
    .sort((a, b) => a.priceMonthly - b.priceMonthly);
}

/**
 * Bahan ajakan paket di halaman yang jatahnya habis. `quotes` hanya terisi
 * kalau `access` "ok"; "forbidden" = anggota ini tidak boleh membeli paket.
 */
export type PlanOffer = {
  plans: PlanUpgrade[];
  quotes: CheckoutQuote[];
  access: "ok" | "forbidden" | "unavailable";
};
