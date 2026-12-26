import Link from "next/link";
import { Button } from "@/components/ui/button";
import type { Invoice } from "@/lib/api/types";
import { formatRupiah, formatTanggalWaktuRingkas } from "@/lib/utils";

/** Jalan kembali ke pembayaran yang ditinggal di tengah jalan. */
export function PendingInvoiceNotice({ entityUlid, invoice }: { entityUlid: string; invoice: Invoice }) {
  return (
    <div className="mt-7 flex flex-col gap-4 rounded-card bg-fc-bg-hero p-6 md:flex-row md:items-center md:justify-between">
      <div>
        <h2 className="text-fc-h3-card font-semibold text-fc-ink">
          Pembayaran {invoice.plan_name} belum selesai
        </h2>
        <p className="mt-1.5 text-fc-body-sm text-fc-ink-soft">
          {formatRupiah(invoice.amount)}, bayar sebelum {formatTanggalWaktuRingkas(invoice.due_at)}.
        </p>
      </div>
      <Button
        className="self-start md:self-auto"
        render={<Link href={`/dashboard/entitas/${entityUlid}/langganan/selesai?invoice=${invoice.id}`} />}
      >
        Lanjutkan pembayaran
      </Button>
    </div>
  );
}
