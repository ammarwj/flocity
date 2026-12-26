import type { Invoice } from "@/lib/api/types";

/**
 * Tagihan terbaru yang masih bisa dibayar. Yang lewat jatuh tempo dilewati:
 * statusnya bisa tetap `pending` kalau metode tidak pernah dipilih.
 * `invoices` terurut terbaru dulu (urutan API).
 */
export function findPayableInvoice(invoices: Invoice[], now: number = Date.now()): Invoice | undefined {
  return invoices.find((invoice) => invoice.status === "pending" && Date.parse(invoice.due_at) > now);
}
