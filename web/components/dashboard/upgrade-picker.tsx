import Link from "next/link";
import { Button } from "@/components/ui/button";
import { formatRupiah } from "@/lib/utils";
import { yearlySavingText } from "@/lib/plan-pricing";
import type { PublicPlan } from "@/lib/api/types";

/**
 * Paket yang lebih tinggi dari paket entitas saat ini — SERVER component
 * (bukan client): memilih paket+periode lalu menavigasi ke
 * `langganan/checkout` adalah navigasi biasa, tidak butuh state client.
 * Upgrade sesungguhnya (tanpa prorasi, CLAUDE.md keputusan user poin 3)
 * terjadi di halaman checkout, bukan di sini.
 */
export function UpgradePicker({
  entityUlid,
  candidatePlans,
}: {
  entityUlid: string;
  candidatePlans: PublicPlan[];
}) {
  if (candidatePlans.length === 0) return null;

  return (
    <div id="upgrade" className="flex flex-col gap-3">
      {candidatePlans.map((plan) => (
        <div
          key={plan.id}
          className="flex flex-wrap items-center justify-between gap-3 rounded-card border border-fc-line bg-fc-surface p-4"
        >
          <div>
            <p className="font-medium text-fc-ink">{plan.name}</p>
            <p className="text-fc-body-sm text-fc-muted">
              {formatRupiah(plan.price_monthly)}/bulan
              {plan.price_yearly !== null && <> &middot; {formatRupiah(plan.price_yearly)}/tahun</>}
            </p>
            {yearlySavingText(plan.price_monthly, plan.price_yearly) && (
              <p className="text-fc-body-sm font-medium text-fc-ok-ink">
                Tahunan: {yearlySavingText(plan.price_monthly, plan.price_yearly)}
              </p>
            )}
          </div>
          {/*
            `outline` untuk KEDUA tombol, bukan `accent` — satu aksen
            kuning per halaman (skill design-system §1), dan halaman ini
            bisa merender beberapa paket kandidat sekaligus. Tombol
            accent dipakai sekali di halaman checkout tujuan ("Bayar
            ..."), bukan di sini.
          */}
          <div className="flex gap-2">
            <Button
              variant="outline"
              size="sm"
              // `min-h-11`: `size="sm"` tingginya 36px, di bawah batas
              // target sentuh 44px (CLAUDE.md "UI & design system").
              className="min-h-11"
              render={<Link href={`/dashboard/entitas/${entityUlid}/langganan/checkout?plan=${plan.slug}&period=monthly`} />}
            >
              Bulanan
            </Button>
            {plan.price_yearly !== null && (
              <Button
                variant="outline"
                size="sm"
                className="min-h-11"
                render={<Link href={`/dashboard/entitas/${entityUlid}/langganan/checkout?plan=${plan.slug}&period=yearly`} />}
              >
                Tahunan
              </Button>
            )}
          </div>
        </div>
      ))}
    </div>
  );
}
