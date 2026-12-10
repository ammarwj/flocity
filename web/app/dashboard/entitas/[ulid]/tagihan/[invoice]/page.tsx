import type { Metadata } from "next";
import { Suspense } from "react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { getEntity } from "@/lib/api/entities";
import { getInvoice } from "@/lib/api/subscriptions";
import { formatRupiah, formatTanggal } from "@/lib/utils";
import type { InvoiceStatus } from "@/lib/api/types";

export const metadata: Metadata = { title: "Detail Tagihan" };

/** Suspense boundary — lihat docblock `profil/page.tsx` untuk alasannya. */
export default function InvoiceDetailPage(
  props: PageProps<"/dashboard/entitas/[ulid]/tagihan/[invoice]">
) {
  return (
    <Suspense fallback={null}>
      <InvoiceDetailContent params={props.params} />
    </Suspense>
  );
}

async function InvoiceDetailContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/tagihan/[invoice]">, "params">) {
  const { ulid, invoice: invoiceUlid } = await params;
  const [entity, invoice] = await Promise.all([getEntity(ulid), getInvoice(invoiceUlid)]);

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="tagihan" />
      </div>

      <div className="mx-auto mt-7 max-w-[560px] rounded-card bg-fc-surface p-7 shadow-fc-card">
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
          <Row label="Jumlah" value={formatRupiah(invoice.amount)} emphasize />
          <Row label="Masa berlaku" value={`${formatTanggal(invoice.period_start)} – ${formatTanggal(invoice.period_end)}`} />
          <Row label="Diterbitkan" value={formatTanggal(invoice.issued_at)} />
          <Row label="Jatuh tempo" value={formatTanggal(invoice.due_at)} />
          {invoice.paid_at && <Row label="Dibayar" value={formatTanggal(invoice.paid_at)} />}
        </dl>

        <div className="mt-6 border-t border-fc-line pt-6">
          <Button
            render={<a href={`/api/invoices/${invoice.id}/pdf`} download={`tagihan-${invoice.number}.pdf`} />}
          >
            Unduh PDF
          </Button>
        </div>
      </div>
    </div>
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

function InvoiceStatusBadge({ status }: { status: InvoiceStatus }) {
  if (status === "paid") return <Badge variant="ok">Lunas</Badge>;
  if (status === "pending") return <Badge variant="outline">Menunggu</Badge>;
  if (status === "refunded") return <Badge variant="outline">Dikembalikan</Badge>;
  return <Badge variant="outline">{status === "expired" ? "Kedaluwarsa" : "Gagal"}</Badge>;
}
