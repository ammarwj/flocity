import type { Metadata } from "next";
import { Suspense } from "react";
import { notFound } from "next/navigation";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { InvoiceStatusPoller } from "@/components/dashboard/invoice-status-poller";
import { getEntity } from "@/lib/api/entities";
import { getInvoice } from "@/lib/api/subscriptions";

export const metadata: Metadata = { title: "Status Pembayaran" };

/**
 * Halaman sukses — `?invoice=<ulid>` dari `SnapCheckoutButton`. Render
 * pertama dibaca di SERVER (`getInvoice`, lewat `apiFetchAuthed`) supaya
 * crawler/refresh langsung melihat status sebenarnya; `InvoiceStatusPoller`
 * (`"use client"`) hanya mengambil alih kalau statusnya masih `pending`.
 *
 * TIDAK PERNAH menulis "Berhasil!" di sini tanpa memeriksa — status
 * datang apa adanya dari `GET /api/invoices/{ulid}` (CLAUDE.md
 * "Pembayaran"). Lihat docblock `InvoiceStatusPoller` untuk detail.
 */
export default function CheckoutDonePage(
  props: PageProps<"/dashboard/entitas/[ulid]/langganan/selesai">
) {
  return (
    <Suspense fallback={null}>
      <CheckoutDoneContent params={props.params} searchParams={props.searchParams} />
    </Suspense>
  );
}

async function CheckoutDoneContent({
  params,
  searchParams,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/langganan/selesai">, "params" | "searchParams">) {
  const { ulid } = await params;
  const sp = await searchParams;
  const invoiceUlid = typeof sp.invoice === "string" ? sp.invoice : undefined;
  if (!invoiceUlid) notFound();

  const [entity, invoice] = await Promise.all([getEntity(ulid), getInvoice(invoiceUlid)]);

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="langganan" />
      </div>

      <div className="mx-auto mt-7 max-w-[560px]">
        <InvoiceStatusPoller initialInvoice={invoice} />
      </div>
    </div>
  );
}
