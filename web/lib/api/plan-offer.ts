import "server-only";
import { cache } from "react";
import { ApiError } from "@/lib/api/client";
import { getPublicPlans } from "@/lib/api/plans";
import { getCheckoutQuotes } from "@/lib/api/subscriptions";
import { plansWithFeature, upgradePlans, type PlanOffer } from "@/lib/plan-upgrade";

/** `cache`: satu halaman bisa punya beberapa ajakan, harganya cukup diminta sekali. */
const loadQuotes = cache(async (ulid: string): Promise<Pick<PlanOffer, "quotes" | "access">> => {
  try {
    return { quotes: await getCheckoutQuotes(ulid), access: "ok" };
  } catch (error) {
    // Selain ApiError (mis. redirect saat sesi berakhir) harus tetap lewat.
    if (!(error instanceof ApiError)) throw error;
    return { quotes: [], access: error.status === 403 ? "forbidden" : "unavailable" };
  }
});

/**
 * Ajakan paket untuk satu fitur. `limit: null` = fitur nyala/mati.
 *
 * `visible` = ajakannya tampil. Harga checkout hanya diminta kalau begitu,
 * karena endpoint-nya dibatasi per menit. Kegagalannya tidak menutup
 * halaman, hanya mengganti modal dengan tautan ke Langganan.
 */
export async function getPlanOffer(
  ulid: string,
  {
    featureKey,
    requires,
    limit,
    visible,
  }: { featureKey: string; requires?: string; limit: number | null; visible: boolean }
): Promise<PlanOffer> {
  const all = await getPublicPlans().catch(() => []);
  const plans = limit === null ? plansWithFeature(all, featureKey) : upgradePlans(all, featureKey, limit, requires);
  if (!visible || plans.length === 0) return { plans, quotes: [], access: "unavailable" };

  return { plans, ...(await loadQuotes(ulid)) };
}
