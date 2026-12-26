import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import Link from "next/link";
import { Suspense } from "react";
import { InvoiceStatusBadge } from "@/components/dashboard/invoice-status-badge";
import { Button } from "@/components/ui/button";
import { getEntity } from "@/lib/api/entities";
import { getInvoice } from "@/lib/api/subscriptions";
import { formatRupiah, formatTanggal } from "@/lib/utils";
import { TransactionSkeleton } from "@/components/dashboard/page-skeletons";

export const metadata: Metadata = { title: "Detail Tagihan" };

/** Suspense boundary — lihat docblock `profil/page.tsx` untuk alasannya. */
export default function InvoiceDetailPage(
  props: PageProps<"/dashboard/entitas/[ulid]/tagihan/[invoice]">
) {
  return (
    <div className="fc-page">
      <PageHeader
        title="Tagihan"
        description="Riwayat pembayaran paket untuk entitas ini."
      />
      <Suspense fallback={<TransactionSkeleton />}>
        <InvoiceDetailContent params={props.params} />
      </Suspense>
    </div>
  );
}

async function InvoiceDetailContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/tagihan/[invoice]">, "params">) {
  const { ulid, invoice: invoiceUlid } = await params;
  // `getEntity` tetap dipanggil walau hasilnya tidak dipakai: ia gerbang akses
  // (entitas orang lain → 404/403) sebelum tagihan dibaca.
  const [, invoice] = await Promise.all([getEntity(ulid), getInvoice(invoiceUlid)]);

  return (
    <>
      <div className="mt-7 max-w-[640px] rounded-card bg-fc-surface p-7 shadow-fc-card">
        <div className="flex items-start justify-between gap-4">
          <div>
            <p className="text-fc-body-sm text-fc-muted">Nomor tagihan</p>
            <p className="font-medium text-fc-ink">{invoice.number}</p>
          </div>
          <InvoiceStatusBadge status={invoice.status} />
        </div>

        {/*
          Nominal, nama paket, dan periode di sini adalah SNAPSHOT invoice
          (`InvoiceResource` dari kolom `_snapshot`, docs/api-contract.md
          §6) — kalau admin mengubah harga paket sesudahnya, angka di
          tagihan lama ini TIDAK berubah (PRD §2.2 aturan 10).
        */}
        <dl className="mt-6 flex flex-col gap-3 text-fc-body-sm">
          <Row label="Paket" value={invoice.plan_name} />
          <Row
            label="Periode"
            value={invoice.billing_period === "yearly" ? "Tahunan" : "Bulanan"}
          />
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
          <Row label="Jumlah" value={formatRupiah(invoice.amount)} emphasize />
          <Row label="Masa berlaku" value={`${formatTanggal(invoice.period_start)} – ${formatTanggal(invoice.period_end)}`} />
          <Row label="Diterbitkan" value={formatTanggal(invoice.issued_at)} />
          <Row label="Jatuh tempo" value={formatTanggal(invoice.due_at)} />
          {invoice.paid_at && <Row label="Dibayar" value={formatTanggal(invoice.paid_at)} />}
        </dl>

        <div className="mt-6 flex flex-wrap gap-3 border-t border-fc-line pt-6">
          {invoice.status === "pending" && (
            <Button render={<Link href={`/dashboard/entitas/${ulid}/langganan/selesai?invoice=${invoice.id}`} />}>
              Lanjutkan pembayaran
            </Button>
          )}
          <Button
            variant={invoice.status === "pending" ? "outline" : "default"}
            render={<a href={`/api/invoices/${invoice.id}/pdf`} download={`tagihan-${invoice.number}.pdf`} />}
          >
            Unduh PDF
          </Button>
        </div>
      </div>
    </>
  );
}

function Row({ label, value, emphasize = false }: { label: string; value: string; emphasize?: boolean }) {
  return (
    <div className="flex items-center justify-between gap-4 border-b border-fc-line pb-3 last:border-b-0 last:pb-0">
      <dt className="text-fc-muted">{label}</dt>
      <dd className={emphasize ? "font-semibold text-fc-ink" : "text-fc-ink-soft"}>{value}</dd>
    </div>
  );
}