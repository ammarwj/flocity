import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { SubscriptionStatusCard } from "@/components/dashboard/subscription-status-card";
import { DowngradePicker } from "@/components/dashboard/downgrade-picker";
import { UpgradePicker } from "@/components/dashboard/upgrade-picker";
import { PendingInvoiceNotice } from "@/components/dashboard/pending-invoice-notice";
import { findPayableInvoice } from "@/lib/pending-invoice";
import { getEntity } from "@/lib/api/entities";
import {
  getCheckoutQuotes,
  getEntitySubscription,
  getSubscriptionHistory,
  listEntityInvoices,
} from "@/lib/api/subscriptions";
import { getPublicPlans } from "@/lib/api/plans";
import { formatRupiah, formatTanggal } from "@/lib/utils";
import { SubscriptionSkeleton } from "@/components/dashboard/page-skeletons";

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
    <div className="fc-page">
      <PageHeader
        title="Langganan"
        description="Paket yang aktif untuk entitas ini dan pilihan untuk meningkatkannya."
      />
      <Suspense fallback={<SubscriptionSkeleton />}>
        <EntitySubscriptionContent params={props.params} />
      </Suspense>
    </div>
  );
}

async function EntitySubscriptionContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/langganan">, "params">) {
  const { ulid } = await params;
  const [entity, subscription, history, plans, quotes, invoices] = await Promise.all([
    getEntity(ulid),
    getEntitySubscription(ulid),
    getSubscriptionHistory(ulid),
    getPublicPlans(),
    getCheckoutQuotes(ulid),
    listEntityInvoices(ulid),
  ]);

  // Hanya paket berbayar AKTIF dengan harga lebih rendah dari paket saat
  // ini bisa menjadi tujuan downgrade — klien tidak menyusun ulang
  // aturan server (CLAUDE.md), filter di sini HANYA untuk menyusun
  // pilihan tombol, server tetap menolak target yang tidak sah.
  const currentPlan = plans.find((plan) => plan.slug === subscription.plan.slug);
  const downgradeCandidates = currentPlan
    ? plans.filter((plan) => plan.price_monthly < currentPlan.price_monthly)
    : [];
  // Upgrade: dipilih SERVER (`is_upgrade`), lengkap dengan kredit prorata.
  // Kredit sama untuk semua pilihan upgrade (sisa nilai paket sekarang),
  // jadi cukup dibaca dari satu baris.
  const upgradeQuotes = quotes.filter((quote) => quote.is_upgrade);
  const pendingInvoice = findPayableInvoice(invoices.data);
  const credit = upgradeQuotes.find((quote) => quote.credit_amount > 0);

  return (
    <>
      {pendingInvoice && <PendingInvoiceNotice entityUlid={entity.id} invoice={pendingInvoice} />}
      <div className="mt-7 grid gap-5 md:grid-cols-[1.3fr_1fr]">
        <SubscriptionStatusCard
          entityUlid={entity.id}
          subscription={subscription}
          renewalQuotes={quotes.filter((quote) => quote.plan.slug === subscription.plan.slug && quote.available)}
        />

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

      {upgradeQuotes.length > 0 && (
        <div className="mt-7 rounded-card bg-fc-surface p-6 shadow-fc-card">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">Tingkatkan paket</h2>
          <p className="mt-1.5 max-w-[70ch] text-fc-body-sm text-fc-muted">
            {credit ? (
              <>
                Sisa nilai paket {subscription.plan.name} Anda,{" "}
                <span className="font-medium text-fc-ink">{formatRupiah(credit.credit_amount)}</span>, sudah
                dipotong dari harga di tombol. Paket baru berlaku penuh mulai tanggal bayar.
              </>
            ) : (
              <>Paket baru berlaku penuh mulai tanggal bayar. Rinciannya tampil lagi sebelum Anda membayar.</>
            )}
          </p>
          {/* Tab baru: membandingkan fitur tidak boleh membuang pengguna dari sini. */}
          <a
            href="/paket#perbandingan"
            target="_blank"
            rel="noopener"
            className="inline-flex min-h-11 items-center text-fc-body-sm font-medium text-fc-primary hover:underline"
          >
            Bandingkan fitur paket
          </a>
          <div className="mt-2">
            <UpgradePicker entityUlid={entity.id} quotes={upgradeQuotes} />
          </div>
        </div>
      )}

      {!subscription.scheduled_plan && downgradeCandidates.length > 0 && (
        <div className="mt-7 rounded-card bg-fc-surface p-6 shadow-fc-card">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">Turunkan paket</h2>
          <p className="mt-1.5 text-fc-body-sm text-fc-muted">
            Penurunan berlaku di akhir periode berjalan. Fitur paket saat ini tetap aktif
            sampai {formatTanggal(subscription.ends_at)}.
          </p>
          <div className="mt-4">
            <DowngradePicker entityUlid={entity.id} candidatePlans={downgradeCandidates} />
          </div>
        </div>
      )}
    </>
  );
}
