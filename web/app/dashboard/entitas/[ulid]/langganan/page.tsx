import type { Metadata } from "next";
import { Suspense } from "react";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { SubscriptionStatusCard } from "@/components/dashboard/subscription-status-card";
import { DowngradePicker } from "@/components/dashboard/downgrade-picker";
import { UpgradePicker } from "@/components/dashboard/upgrade-picker";
import { getEntity } from "@/lib/api/entities";
import { getEntitySubscription, getSubscriptionHistory } from "@/lib/api/subscriptions";
import { getPublicPlans } from "@/lib/api/plans";
import { formatTanggal } from "@/lib/utils";

export const metadata: Metadata = { title: "Langganan" };

/**
 * Dashboard langganan satu entitas (PRD §7.1, docs/phase2-progress.md
 * Tahap 8). `<Suspense>` karena membaca cookie httpOnly (pola sama
 * dengan `profil/page.tsx`) — di balik login, bukan halaman publik.
 */
export default function EntitySubscriptionPage(
  props: PageProps<"/dashboard/entitas/[ulid]/langganan">
) {
  return (
    <Suspense fallback={null}>
      <EntitySubscriptionContent params={props.params} />
    </Suspense>
  );
}

async function EntitySubscriptionContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/langganan">, "params">) {
  const { ulid } = await params;
  const [entity, subscription, history, plans] = await Promise.all([
    getEntity(ulid),
    getEntitySubscription(ulid),
    getSubscriptionHistory(ulid),
    getPublicPlans(),
  ]);

  // Hanya paket berbayar AKTIF dengan harga lebih rendah dari paket saat
  // ini bisa menjadi tujuan downgrade — klien tidak menyusun ulang
  // aturan server (CLAUDE.md), filter di sini HANYA untuk menyusun
  // pilihan tombol, server tetap menolak target yang tidak sah.
  const currentPlan = plans.find((plan) => plan.slug === subscription.plan.slug);
  const downgradeCandidates = currentPlan
    ? plans.filter((plan) => plan.price_monthly < currentPlan.price_monthly)
    : [];
  const upgradeCandidates = currentPlan
    ? plans.filter((plan) => plan.price_monthly > currentPlan.price_monthly)
    : plans.filter((plan) => plan.price_monthly > 0);

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="langganan" />
      </div>

      <div className="mt-7 grid gap-5 md:grid-cols-[1.3fr_1fr]">
        <SubscriptionStatusCard entityUlid={entity.id} subscription={subscription} />

        <div className="flex flex-col gap-3 rounded-card bg-fc-surface p-6 shadow-fc-card">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">Riwayat perubahan paket</h2>
          {history.data.length === 0 ? (
            <p className="text-fc-body text-fc-muted">Belum ada perubahan paket tercatat.</p>
          ) : (
            <ul className="flex flex-col gap-2.5 text-fc-body-sm text-fc-ink-soft">
              {history.data.slice(0, 5).map((entry) => (
                <li key={entry.id}>
                  <span className="font-medium text-fc-ink">{entry.to_plan.name}</span>
                  {entry.from_plan && <> (dari {entry.from_plan.name})</>} &middot;{" "}
                  {formatTanggal(entry.created_at)}
                </li>
              ))}
            </ul>
          )}
        </div>
      </div>

      {upgradeCandidates.length > 0 && (
        <div className="mt-7 rounded-card bg-fc-surface p-6 shadow-fc-card">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">Tingkatkan paket</h2>
          <p className="mt-1.5 text-fc-body-sm text-fc-muted">
            Harga penuh berlaku langsung, periode baru dimulai dari tanggal bayar — rinciannya
            tampil lagi sebelum Anda membayar.
          </p>
          <div className="mt-4">
            <UpgradePicker entityUlid={entity.id} candidatePlans={upgradeCandidates} />
          </div>
        </div>
      )}

      {!subscription.scheduled_plan && downgradeCandidates.length > 0 && (
        <div className="mt-7 rounded-card bg-fc-surface p-6 shadow-fc-card">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">Turunkan paket</h2>
          <p className="mt-1.5 text-fc-body-sm text-fc-muted">
            Penurunan berlaku di akhir periode berjalan — fitur paket saat ini tetap aktif
            sampai {formatTanggal(subscription.ends_at)}.
          </p>
          <div className="mt-4">
            <DowngradePicker entityUlid={entity.id} candidatePlans={downgradeCandidates} />
          </div>
        </div>
      )}
    </div>
  );
}
