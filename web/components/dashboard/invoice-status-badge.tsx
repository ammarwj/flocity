import { Badge } from "@/components/ui/badge";
import type { InvoiceStatus } from "@/lib/api/types";

export const INVOICE_STATUS_LABELS: Record<InvoiceStatus, string> = {
  pending: "Menunggu",
  paid: "Lunas",
  failed: "Gagal",
  expired: "Kedaluwarsa",
  refunded: "Dikembalikan",
};

/**
 * Status tagihan/pembayaran, satu tempat untuk dashboard entitas dan admin.
 * Hanya "Lunas" yang berwarna: status lain adalah keterangan, bukan
 * peringatan, jadi tidak ada badge merah di daftar yang mayoritas barisnya
 * memang menunggu atau kedaluwarsa wajar.
 */
export function InvoiceStatusBadge({ status }: { status: InvoiceStatus }) {
  return (
    <Badge variant={status === "paid" ? "ok" : "outline"}>
      {INVOICE_STATUS_LABELS[status] ?? status}
    </Badge>
  );
}
