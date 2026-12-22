import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { notFound } from "next/navigation";
import Link from "next/link";
import { SnapCheckoutButton } from "@/components/dashboard/snap-checkout-button";
import { getEntity } from "@/lib/api/entities";
import { getCheckoutQuotes, getEntitySubscription } from "@/lib/api/subscriptions";
import { getPublicPlans } from "@/lib/api/plans";
import { formatRupiah, formatTanggal } from "@/lib/utils";
import { yearlySavingText } from "@/lib/plan-pricing";
import type { BillingPeriod } from "@/lib/api/types";

export const metadata: Metadata = { title: "Checkout Langganan" };

/**
 * Checkout satu paket, satu periode (PRD §7.2, docs/phase2-progress.md
 * Tahap 8). `?plan=<slug>&period=monthly|yearly` di query — dipilih di
 * `/paket` atau di halaman langganan, bukan dropdown di sini (satu
 * tujuan per kunjungan ke halaman ini, lebih jelas untuk diverifikasi
 * sebagai pemilik warung sebelum membayar).
 *
 * Harga, kredit upgrade prorata, dan yang dibayar dari `checkout-quotes`
 * (keputusan user 2026-12-23), rumus yang sama dengan yang menagih, jadi
 * angka di tombol sama persis dengan invoice. Perpanjangan paket yang
 * sama tidak diberi kredit; kalau masih ada sisa periode, itu dikatakan
 * SEBELUM bayar, paragraf biasa tepat di atas tombol.
 */
export default function CheckoutPage(
  props: PageProps<"/dashboard/entitas/[ulid]/langganan/checkout">
) {
  return (
    <Suspense fallback={null}>
      <CheckoutContent params={props.params} searchParams={props.searchParams} />
    </Suspense>
  );
}

async function CheckoutContent({
  params,
  searchParams,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/langganan/checkout">, "params" | "searchParams">) {
  const { ulid } = await params;
  const sp = await searchParams;
  const planSlug = typeof sp.plan === "string" ? sp.plan : undefined;
  const period: BillingPeriod = sp.period === "yearly" ? "yearly" : "monthly";

  const [entity, subscription, plans, quotes] = await Promise.all([
    getEntity(ulid),
    getEntitySubscription(ulid),
    getPublicPlans(),
    getCheckoutQuotes(ulid),
  ]);

  const plan = plans.find((candidate) => candidate.slug === planSlug);
  const quote = quotes.find((candidate) => candidate.plan.slug === planSlug && candidate.billing_period === period);
  if (!plan || !quote) notFound();

  const amount = quote.available ? quote.amount_due : quote.list_price;
  // Rincian kredit hanya untuk pilihan yang bisa dibayar. Pilihan yang
  // tertutup kredit tidak ditawarkan (keputusan user 2026-12-23), jadi
  // "Rp0 dibayar sekarang" tidak pernah tampil.
  const hasCredit = quote.available && quote.credit_amount > 0;

  // Sisa periode yang TIDAK jadi kredit (perpanjangan atau paket lain yang
  // bukan upgrade) tetap hangus, dan itu dikatakan sebelum bayar.
  const hasRemainingPeriod =
    quote.credit_amount === 0 &&
    subscription.ends_at !== null &&
    subscription.status !== "expired" &&
    new Date(subscription.ends_at) > new Date();

  return (
    <div className="fc-page">
      <PageHeader
        title="Langganan"
        description="Paket yang aktif untuk entitas ini dan pilihan untuk meningkatkannya."
      />
      <div className="mt-7 max-w-[640px] rounded-card bg-fc-surface p-7 shadow-fc-card">
        <h2 className="text-fc-h3-card font-semibold text-fc-ink">
          Checkout {plan.name}
        </h2>
        <p className="mt-3 flex items-baseline gap-1.5">
          <span className="text-fc-stat font-extrabold tabular-nums text-fc-ink">{formatRupiah(amount)}</span>
          <span className="text-fc-body-sm text-fc-muted">
            {hasCredit ? "dibayar sekarang" : `/ ${period === "yearly" ? "tahun" : "bulan"}`}
          </span>
        </p>

        {hasCredit && (
          <dl className="mt-4 flex flex-col gap-2 border-y border-fc-line py-4 text-fc-body-sm">
            <div className="flex justify-between gap-4">
              <dt className="text-fc-muted">
                {plan.name} {period === "yearly" ? "tahunan" : "bulanan"}
              </dt>
              <dd className="shrink-0 whitespace-nowrap tabular-nums text-fc-ink-soft">{formatRupiah(quote.list_price)}</dd>
            </div>
            <div className="flex justify-between gap-4">
              <dt className="text-fc-muted">
                Kredit sisa paket
                {quote.credit_description && (
                  <span className="block text-fc-tag font-normal">{quote.credit_description}</span>
                )}
              </dt>
              <dd className="shrink-0 whitespace-nowrap tabular-nums font-medium text-fc-ok-ink">
                &minus;{formatRupiah(quote.credit_amount)}
              </dd>
            </div>
          </dl>
        )}
        {period === "yearly" && yearlySavingText(plan.price_monthly, plan.price_yearly) && (
          <p className="mt-2 text-fc-body-sm text-fc-muted">
            Dibanding bayar bulanan 12 kali:{" "}
            <span className="font-medium text-fc-ok-ink">
              {yearlySavingText(plan.price_monthly, plan.price_yearly)}
            </span>
          </p>
        )}

        {hasCredit && (
          <p className="mt-4 text-fc-body-sm text-fc-ink-soft">
            Paket {plan.name} berlaku penuh satu {period === "yearly" ? "tahun" : "bulan"} mulai tanggal
            bayar. Paket {subscription.plan.name} berhenti saat pembayaran dikonfirmasi.
          </p>
        )}

        {!quote.available && (
          <p
            role="alert"
            className="mt-5 rounded-float bg-fc-bg-hero px-4 py-3 text-fc-body-sm text-fc-ink-soft"
          >
            Sisa nilai paket Anda masih lebih besar dari harga ini, jadi pilihan ini belum bisa
            dibayar. Pilih periode tahunan atau paket lain.
          </p>
        )}

        {hasRemainingPeriod && (
          <p
            role="alert"
            className="mt-5 rounded-float bg-fc-bg-hero px-4 py-3 text-fc-body-sm text-fc-ink-soft"
          >
            Paket Anda saat ini ({subscription.plan.name}) masih berlaku sampai{" "}
            {formatTanggal(subscription.ends_at)}. Membayar sekarang memulai periode baru dari
            hari ini. Sisa masa paket lama tidak dihitung ke periode baru.
          </p>
        )}

        {quote.available && (
          <div className="mt-6">
            <SnapCheckoutButton
              entityUlid={entity.id}
              planUlid={plan.id}
              billingPeriod={period}
              label={`Bayar ${formatRupiah(amount)}`}
            />
          </div>
        )}

        {quote.available && (
          <p className="mt-4 text-fc-body-sm text-fc-muted">
            Pembayaran diproses Midtrans. Paket aktif setelah pembayaran dikonfirmasi. Ini bisa
            memakan waktu beberapa saat untuk metode transfer bank/gerai ritel.
          </p>
        )}

        <Link
          href={`/dashboard/entitas/${entity.id}/langganan`}
          className="mt-2 inline-flex min-h-11 items-center text-fc-body-sm font-medium text-fc-primary hover:underline"
        >
          Batalkan dan kembali
        </Link>
      </div>
    </div>
  );
}
