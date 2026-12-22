import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { AccessDenied } from "@/components/admin/access-denied";
import { InvoiceStatusBadge } from "@/components/dashboard/invoice-status-badge";
import { Button } from "@/components/ui/button";
import { getAdminInvoiceDetail } from "@/lib/api/admin";
import type { AdminInvoiceDetail, AdminInvoiceHistoryEntry, AdminPayment } from "@/lib/api/admin-types";
import { ApiError } from "@/lib/api/client";
import { auditActionLabel } from "@/lib/audit-labels";
import { cn } from "@/lib/cn";
import { fraudStatusLabel, paymentTypeLabel } from "@/lib/payment-labels";
import { formatRupiah, formatTanggal, formatTanggalWaktu, formatTanggalWaktuRingkas } from "@/lib/utils";

/** Di balik login, tidak ada yang bisa di-prerender (lihat `app/admin/audit-log/page.tsx`). */
export const instant = false;

export const metadata: Metadata = { title: "Detail transaksi" };

async function load(ulid: string): Promise<AdminInvoiceDetail | "forbidden" | "not_found"> {
  try {
    return await getAdminInvoiceDetail(ulid);
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    if (error instanceof ApiError && error.status === 404) return "not_found";
    throw error;
  }
}

const REJECTED_REASON_LABELS: Record<string, string> = {
  gross_amount_kurang_dari_invoice: "Nominal dari Midtrans lebih kecil dari tagihan, tidak diaktifkan.",
};

/**
 * Satu tagihan beserta semua percobaan bayarnya dan riwayat kejadiannya.
 * Riwayat diambil dari audit log (bentuk terpilih); isi mentah notifikasi
 * Midtrans sengaja tidak pernah sampai ke sini (docs/api-contract.md §5),
 * jadi halaman menunjuk ke dashboard Midtrans untuk itu.
 */
export default async function AdminTransactionDetailPage(props: PageProps<"/admin/transaksi/[invoice]">) {
  const { invoice: ulid } = await props.params;
  const result = await load(ulid);

  if (result === "not_found") notFound();

  if (result === "forbidden") {
    return (
      <div className="fc-page">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          Detail transaksi
        </h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak melihat transaksi pembayaran." />
        </div>
      </div>
    );
  }

  const invoice = result;

  return (
    <div className="fc-page">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div className="min-w-0">
          <h1 className="text-fc-h2 font-bold tracking-[-0.8px] break-all text-fc-ink max-[900px]:text-[22px] max-[900px]:tracking-[-0.4px]">
            {invoice.number}
          </h1>
          <p className="mt-2 text-fc-body text-fc-muted">
            {invoice.entity?.name ?? "Entitas tidak ditemukan"}, paket {invoice.plan_name}{" "}
            {invoice.billing_period === "yearly" ? "tahunan" : "bulanan"}
          </p>
        </div>
        <Button variant="outline" render={<Link href="/admin/transaksi" />}>
          Kembali ke Transaksi
        </Button>
      </div>

      <div className="mt-8 grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_420px]">
        <div className="flex min-w-0 flex-col gap-6">
          <section aria-labelledby="riwayat" className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
            <h2 id="riwayat" className="text-fc-h3-card font-semibold text-fc-ink">
              Riwayat
            </h2>
            <p className="mt-1 max-w-[70ch] text-fc-body-sm text-fc-muted">
              Tagihan diterbitkan, lalu setiap notifikasi Midtrans yang diproses. Isi mentah
              notifikasi ada di dashboard Midtrans, cari dengan order id di atas.
            </p>

            {invoice.history.length === 0 ? (
              <p className="mt-6 rounded-float border border-dashed border-fc-line p-5 text-fc-body-sm text-fc-muted">
                Belum ada kejadian tercatat untuk tagihan ini.
              </p>
            ) : (
              <ol className="mt-6 flex flex-col">
                {invoice.history.map((entry, index) => (
                  <HistoryItem
                    key={`${entry.created_at}-${index}`}
                    entry={entry}
                    last={index === invoice.history.length - 1}
                  />
                ))}
              </ol>
            )}
          </section>

          <section aria-labelledby="percobaan" className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
            <h2 id="percobaan" className="text-fc-h3-card font-semibold text-fc-ink">
              Percobaan bayar
            </h2>
            <p className="mt-1 max-w-[70ch] text-fc-body-sm text-fc-muted">
              Transaksi Midtrans yang dibuat dari tagihan ini. Biasanya satu; lebih dari satu
              berarti pembeli memulai ulang pembayaran.
            </p>

            {invoice.payments.length === 0 ? (
              <p className="mt-6 rounded-float border border-dashed border-fc-line p-5 text-fc-body-sm text-fc-muted">
                Belum ada percobaan bayar.
              </p>
            ) : (
              <ul className="mt-5 flex flex-col">
                {invoice.payments.map((payment) => (
                  <PaymentAttempt key={payment.id} payment={payment} />
                ))}
              </ul>
            )}
          </section>
        </div>

        <aside aria-label="Ringkasan tagihan" className="order-first rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5 xl:order-none">
          <div className="flex items-start justify-between gap-4">
            <div>
              <p className="text-fc-body-sm text-fc-muted">Jumlah tagihan</p>
              <p className="mt-1 text-fc-stat font-extrabold tabular-nums text-fc-ink">
                {formatRupiah(invoice.amount)}
              </p>
            </div>
            <InvoiceStatusBadge status={invoice.status} />
          </div>

          <dl className="mt-6 flex flex-col gap-3 text-fc-body-sm">
            <Row label="Entitas" value={invoice.entity?.name ?? "-"} />
            <Row label="Paket" value={invoice.plan_name} />
            <Row label="Periode" value={invoice.billing_period === "yearly" ? "Tahunan" : "Bulanan"} />
            {(invoice.credit_amount > 0 || invoice.discount_amount > 0) && invoice.list_price !== null && (
              <Row label="Harga paket" value={formatRupiah(invoice.list_price)} />
            )}
            {invoice.discount_amount > 0 && (
              <Row
                label={invoice.discount_code ? `Diskon (${invoice.discount_code})` : "Diskon"}
                value={`\u2212${formatRupiah(invoice.discount_amount)}`}
              />
            )}
            {invoice.credit_amount > 0 && (
              <Row label="Kredit sisa paket" value={`\u2212${formatRupiah(invoice.credit_amount)}`} />
            )}
            <Row label="Masa berlaku" value={`${formatTanggal(invoice.period_start)} – ${formatTanggal(invoice.period_end)}`} />
            <Row label="Diterbitkan" value={formatTanggalWaktuRingkas(invoice.issued_at)} />
            <Row label="Jatuh tempo" value={formatTanggalWaktuRingkas(invoice.due_at)} />
            {invoice.paid_at && <Row label="Dibayar" value={formatTanggalWaktuRingkas(invoice.paid_at)} />}
          </dl>

          <div className="mt-6 border-t border-fc-line pt-6">
            <Button
              variant="outline"
              render={<a href={`/api/invoices/${invoice.id}/pdf`} download={`tagihan-${invoice.number}.pdf`} />}
            >
              Unduh PDF
            </Button>
          </div>
        </aside>
      </div>
    </div>
  );
}

function HistoryItem({ entry, last }: { entry: AdminInvoiceHistoryEntry; last: boolean }) {
  const label = auditActionLabel(entry.action) ?? entry.action;
  const fraud = entry.fraud_status && entry.fraud_status !== "accept" ? fraudStatusLabel(entry.fraud_status) : null;
  const rejected = entry.rejected_reason
    ? REJECTED_REASON_LABELS[entry.rejected_reason] ?? entry.rejected_reason
    : null;
  const actor = entry.actor_type === "system" ? "oleh sistem (notifikasi Midtrans)" : entry.actor ? `oleh ${entry.actor}` : "aktor tidak tercatat";

  return (
    <li className="relative grid grid-cols-[20px_minmax(0,1fr)] gap-x-3">
      {/* Garis penghubung: urutan waktu memang informasinya. */}
      {!last && <span aria-hidden className="absolute top-5 bottom-0 left-[9px] w-0.5 bg-fc-line" />}
      <span
        aria-hidden
        className={cn(
          "relative mt-1.5 size-5 rounded-full border-4 border-fc-surface",
          entry.action === "payment.paid" || entry.action === "invoice.settled_by_discount" ? "bg-fc-ok-ink" : rejected || fraud ? "bg-fc-danger-cta" : "bg-fc-step"
        )}
      />
      <div className={cn("min-w-0", !last && "pb-6")}>
        <p className="text-fc-body font-semibold text-fc-ink">{label}</p>
        <p className="text-fc-body-sm text-fc-muted">
          {formatTanggalWaktu(entry.created_at)}, {actor}
        </p>
        {entry.transaction_status && (
          <p className="mt-1 text-fc-tag font-normal text-fc-muted">
            Status Midtrans: {entry.transaction_status}
          </p>
        )}
        {fraud && <p className="mt-1 text-fc-body-sm font-medium text-fc-danger-cta">{fraud}</p>}
        {rejected && <p className="mt-1 text-fc-body-sm font-medium text-fc-danger-cta">{rejected}</p>}
      </div>
    </li>
  );
}

function PaymentAttempt({ payment }: { payment: AdminPayment }) {
  const fraud = payment.fraud_status && payment.fraud_status !== "accept"
    ? fraudStatusLabel(payment.fraud_status)
    : null;

  return (
    <li className="flex flex-col gap-2 border-b border-fc-line py-4 first:pt-0 last:border-b-0 last:pb-0">
      <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
        <p className="text-fc-body font-semibold tabular-nums text-fc-ink">
          {formatRupiah(payment.amount)}
          <span className="font-normal text-fc-muted">, {paymentTypeLabel(payment.payment_type)}</span>
        </p>
        <InvoiceStatusBadge status={payment.status} />
      </div>
      <dl className="grid gap-x-4 gap-y-1 text-fc-body-sm sm:grid-cols-[120px_minmax(0,1fr)]">
        <dt className="text-fc-muted">Dibuat</dt>
        <dd className="text-fc-ink-soft">{formatTanggalWaktu(payment.created_at)}</dd>
        <dt className="text-fc-muted">Transaction id</dt>
        <dd className="break-all text-fc-ink-soft">{payment.gateway_transaction_id ?? "Belum ada (pembeli belum memilih metode)"}</dd>
      </dl>
      {fraud && <p className="text-fc-body-sm font-medium text-fc-danger-cta">{fraud}</p>}
    </li>
  );
}

function Row({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex items-start justify-between gap-4 border-b border-fc-line pb-3 last:border-b-0 last:pb-0">
      <dt className="shrink-0 text-fc-muted">{label}</dt>
      <dd className="text-right text-fc-ink-soft">{value}</dd>
    </div>
  );
}
