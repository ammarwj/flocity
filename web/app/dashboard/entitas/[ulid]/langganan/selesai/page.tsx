import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { notFound } from "next/navigation";
import { InvoiceStatusPoller } from "@/components/dashboard/invoice-status-poller";
import { getEntity } from "@/lib/api/entities";
import { getInvoice } from "@/lib/api/subscriptions";
import { TransactionSkeleton } from "@/components/dashboard/page-skeletons";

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
    <div className="fc-page">
      <PageHeader
        title="Langganan"
        description="Paket yang aktif untuk entitas ini dan pilihan untuk meningkatkannya."
      />
      <Suspense fallback={<TransactionSkeleton />}>
        <CheckoutDoneContent params={props.params} searchParams={props.searchParams} />
      </Suspense>
    </div>
  );
}

async function CheckoutDoneContent({
  params,
  searchParams,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/langganan/selesai">, "params" | "searchParams">) {
  const { ulid } = await params;
  const sp = await searchParams;
  // Halaman ini juga `callbacks.finish` Snap (`MidtransSnapService::finishUrl`),
  // dan Midtrans menempelkan `?order_id=…&status_code=…` ke URL itu. URL-nya
  // sudah punya `?invoice=`, jadi kalau tempelan itu memakai `?` lagi,
  // `invoice` terbaca "ULID?order_id=…". Potong di `?` pertama: ULID tidak
  // pernah memuatnya.
  const invoiceUlid = typeof sp.invoice === "string" ? sp.invoice.split("?")[0] || undefined : undefined;
  if (!invoiceUlid) notFound();

  // `getEntity` tetap dipanggil walau hasilnya tidak dipakai: ia gerbang akses
  // (entitas orang lain → 404/403) sebelum tagihan dibaca.
  const [, invoice] = await Promise.all([getEntity(ulid), getInvoice(invoiceUlid)]);

  return (
    <>
      <div className="mt-7 max-w-[640px]">
        {/* `key`: ganti metode memindahkan halaman ini ke tagihan pengganti. */}
        <InvoiceStatusPoller key={invoice.id} entityUlid={ulid} initialInvoice={invoice} />
      </div>
    </>
  );
}
