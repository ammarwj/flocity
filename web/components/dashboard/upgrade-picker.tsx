import Link from "next/link";
import { Button } from "@/components/ui/button";
import { formatRupiah } from "@/lib/utils";
import { yearlySavingText } from "@/lib/plan-pricing";
import type { CheckoutQuote } from "@/lib/api/types";

/**
 * Paket yang lebih tinggi dari paket entitas saat ini, dengan harga yang
 * SUDAH dipotong kredit sisa paket lama (upgrade prorata, keputusan user
 * 2026-12-23). Semua angka dan flag dari `GET .../checkout-quotes`:
 * `is_upgrade` memilih paket, `available` memutuskan periode yang bisa
 * dipilih, `amount_due` adalah yang dibayar. Komponen ini tidak menghitung
 * apa pun.
 *
 * SERVER component: memilih paket+periode lalu menavigasi ke
 * `langganan/checkout` adalah navigasi biasa.
 */
export function UpgradePicker({
  entityUlid,
  quotes,
}: {
  entityUlid: string;
  quotes: CheckoutQuote[];
}) {
  const plans = groupByPlan(quotes.filter((quote) => quote.is_upgrade));
  if (plans.length === 0) return null;

  return (
    <div id="upgrade" className="flex flex-col gap-3">
      {plans.map(({ plan, options }) => {
        const unavailable = options.filter((option) => !option.available);
        const monthly = options.find((option) => option.billing_period === "monthly")?.list_price;
        const yearly = options.find((option) => option.billing_period === "yearly")?.list_price ?? null;
        const saving = monthly !== undefined ? yearlySavingText(monthly, yearly) : null;
        return (
          <div
            key={plan.id}
            className="flex flex-wrap items-center justify-between gap-3 rounded-card border border-fc-line bg-fc-surface p-4"
          >
            <div className="min-w-0">
              <p className="font-medium text-fc-ink">{plan.name}</p>
              <p className="text-fc-body-sm text-fc-muted">
                {options.map((option, index) => (
                  <span key={option.billing_period}>
                    {index > 0 && ", "}
                    {formatRupiah(option.list_price)}/{option.billing_period === "yearly" ? "tahun" : "bulan"}
                  </span>
                ))}
              </p>
              {saving && (
                <p className="text-fc-body-sm font-medium text-fc-ok-ink">Tahunan: {saving}</p>
              )}
              {unavailable.map((option) => (
                <p key={option.billing_period} className="text-fc-body-sm text-fc-muted">
                  {option.billing_period === "yearly" ? "Tahunan" : "Bulanan"} belum bisa dipilih: sisa nilai
                  paket Anda masih lebih besar dari harganya.
                </p>
              ))}
            </div>
            {/*
              `outline` untuk semua tombol, bukan `accent`: satu aksen kuning
              per halaman (skill design-system §1). Aksen dipakai sekali di
              halaman checkout ("Bayar ...").
            */}
            <div className="flex flex-wrap gap-2">
              {options
                .filter((option) => option.available)
                .map((option) => (
                  <Button
                    key={option.billing_period}
                    variant="outline"
                    size="sm"
                    // `min-h-11`: `size="sm"` 36px, di bawah target sentuh 44px.
                    className="min-h-11"
                    render={
                      <Link
                        href={`/dashboard/entitas/${entityUlid}/langganan/checkout?plan=${plan.slug}&period=${option.billing_period}`}
                      />
                    }
                  >
                    {option.billing_period === "yearly" ? "Tahunan" : "Bulanan"} {formatRupiah(option.amount_due)}
                  </Button>
                ))}
            </div>
          </div>
        );
      })}
    </div>
  );
}

function groupByPlan(quotes: CheckoutQuote[]) {
  const groups = new Map<string, { plan: CheckoutQuote["plan"]; options: CheckoutQuote[] }>();
  for (const quote of quotes) {
    const group = groups.get(quote.plan.id) ?? { plan: quote.plan, options: [] };
    group.options.push(quote);
    groups.set(quote.plan.id, group);
  }
  return [...groups.values()];
}
