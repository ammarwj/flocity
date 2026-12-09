import type { Metadata } from "next";
import { Suspense } from "react";
import Link from "next/link";
import { Badge } from "@/components/ui/badge";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { getEntity } from "@/lib/api/entities";
import { listEntityInvoices } from "@/lib/api/subscriptions";
import { formatRupiah, formatTanggal } from "@/lib/utils";
import type { Invoice, InvoiceStatus } from "@/lib/api/types";

export const metadata: Metadata = { title: "Tagihan" };

/** Suspense boundary — lihat docblock `profil/page.tsx` untuk alasannya. */
export default function EntityInvoicesPage(
  props: PageProps<"/dashboard/entitas/[ulid]/tagihan">
) {
  return (
    <Suspense fallback={null}>
      <EntityInvoicesContent params={props.params} />
    </Suspense>
  );
}

async function EntityInvoicesContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/tagihan">, "params">) {
  const { ulid } = await params;
  const [entity, invoices] = await Promise.all([getEntity(ulid), listEntityInvoices(ulid)]);

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="tagihan" />
      </div>

      {/*
        Entitas tanpa invoice sama sekali — panel BERBINGKAI dengan
        pesan, bukan heading tanpa isi (skill design-system §7 "panel
        kosong tidak menyisakan label sendirian").
      */}
      {invoices.data.length === 0 ? (
        <div className="mt-7 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">
            Belum ada tagihan. Tagihan akan muncul di sini sesudah Anda membeli paket berbayar.
          </p>
        </div>
      ) : (
        <Table className="mt-7">
          <TableHeader>
            <TableRow>
              <TableHead>Nomor</TableHead>
              <TableHead>Paket</TableHead>
              {/* Nominal rata KANAN: satu kolom angka dibaca dengan
                  membandingkan digitnya, dan rata kiri membuat ribuan
                  dan puluhan ribu tidak sejajar. `tabular-nums` sudah
                  ada di selnya; keduanya bekerja berpasangan. */}
              <TableHead className="text-right">Jumlah</TableHead>
              <TableHead>Status</TableHead>
              <TableHead>Diterbitkan</TableHead>
              <TableHead className="text-right">Aksi</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {invoices.data.map((invoice: Invoice) => (
              <TableRow key={invoice.id}>
                <TableCell className="font-medium text-fc-ink">{invoice.number}</TableCell>
                <TableCell className="text-fc-body-sm text-fc-ink-soft">{invoice.plan_name}</TableCell>
                <TableCell className="text-right tabular-nums text-fc-body-sm text-fc-ink">
                  {formatRupiah(invoice.amount)}
                </TableCell>
                <TableCell>
                  <InvoiceStatusBadge status={invoice.status} />
                </TableCell>
                <TableCell className="text-fc-body-sm text-fc-muted">
                  {formatTanggal(invoice.issued_at)}
                </TableCell>
                <TableCell className="text-right">
                  <Link
                    href={`/dashboard/entitas/${entity.id}/tagihan/${invoice.id}`}
                    className="inline-flex min-h-11 items-center text-fc-body-sm font-medium text-fc-primary hover:underline"
                  >
                    Lihat
                  </Link>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      )}
    </div>
  );
}

function InvoiceStatusBadge({ status }: { status: InvoiceStatus }) {
  if (status === "paid") return <Badge variant="ok">Lunas</Badge>;
  if (status === "pending") return <Badge variant="outline">Menunggu</Badge>;
  if (status === "refunded") return <Badge variant="outline">Dikembalikan</Badge>;
  return <Badge variant="outline">{status === "expired" ? "Kedaluwarsa" : "Gagal"}</Badge>;
}
