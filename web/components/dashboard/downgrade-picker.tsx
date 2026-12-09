"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { formatRupiah } from "@/lib/utils";
import { scheduleDowngradeAction } from "@/app/dashboard/entitas/[ulid]/langganan/actions";
import type { PublicPlan } from "@/lib/api/types";

/**
 * Daftar paket yang LEBIH RENDAH dari paket entitas saat ini
 * (`candidatePlans` sudah difilter pemanggil — lihat page.tsx). Downgrade
 * berlaku akhir periode (keputusan user 2026-12-09 poin 1): klik di sini
 * TIDAK langsung memutus akses, hanya menjadwalkan.
 */
export function DowngradePicker({
  entityUlid,
  candidatePlans,
}: {
  entityUlid: string;
  candidatePlans: PublicPlan[];
}) {
  const router = useRouter();
  const [pendingSlug, setPendingSlug] = useState<string | null>(null);

  if (candidatePlans.length === 0) return null;

  async function handleClick(plan: PublicPlan) {
    setPendingSlug(plan.slug);
    const result = await scheduleDowngradeAction(entityUlid, plan.id);
    setPendingSlug(null);

    if (!result.success) {
      toast.error(result.message ?? "Gagal menjadwalkan penurunan paket.");
      return;
    }

    toast.success("Penurunan dijadwalkan");
    router.refresh();
  }

  return (
    <div className="flex flex-col gap-3">
      {candidatePlans.map((plan) => (
        <div
          key={plan.id}
          className="flex flex-wrap items-center justify-between gap-3 rounded-card border border-fc-line bg-fc-surface p-4"
        >
          <div>
            <p className="font-medium text-fc-ink">{plan.name}</p>
            <p className="text-fc-body-sm text-fc-muted">
              {plan.price_monthly === 0 ? "Gratis" : `${formatRupiah(plan.price_monthly)}/bulan`}
            </p>
          </div>
          <Button
            variant="outline"
            size="sm"
            // `min-h-11`: `size="sm"` tingginya 36px, di bawah batas
            // target sentuh 44px (CLAUDE.md "UI & design system").
            className="min-h-11"
            disabled={pendingSlug === plan.slug}
            onClick={() => handleClick(plan)}
          >
            {pendingSlug === plan.slug ? "Memproses..." : `Turunkan ke ${plan.name}`}
          </Button>
        </div>
      ))}
    </div>
  );
}
