import "server-only";

import { apiFetchAuthed } from "@/lib/api/authed-client";
import type {
  ApiCollection,
  ApiResource,
  AppliedDiscount,
  CheckoutQuote,
  EntitySubscription,
  Invoice,
  SubscriptionHistoryEntry,
} from "@/lib/api/types";

/**
 * Klien API langganan & invoice satu entitas (docs/api-contract.md §6,
 * Phase 2 Tahap 5 & 7; diverifikasi dari `SubscriptionController` dan
 * `InvoiceController`). Pola sama dengan `lib/api/entities.ts` — path +
 * bentuk response saja, tidak ada state tersembunyi.
 */

export async function getEntitySubscription(ulid: string): Promise<EntitySubscription> {
  const res = await apiFetchAuthed<ApiResource<EntitySubscription>>(
    `/api/entities/${ulid}/subscription`
  );
  return res.data;
}

/** Harga, kredit upgrade prorata, dan yang harus dibayar per paket x periode. */
export async function getCheckoutQuotes(ulid: string): Promise<CheckoutQuote[]> {
  return (await getCheckoutQuotesWithCode(ulid, null)).quotes;
}

/**
 * Sama dengan `getCheckoutQuotes`, dengan kode diskon. Kode yang tidak
 * berlaku untuk entitas ini membalas 422 (`ApiError`, pesan di
 * `errors.discount_code`); pemanggil yang menampilkannya inline.
 */
export async function getCheckoutQuotesWithCode(
  ulid: string,
  code: string | null
): Promise<{ quotes: CheckoutQuote[]; discount: AppliedDiscount | null }> {
  const query = code ? `?code=${encodeURIComponent(code)}` : "";
  const res = await apiFetchAuthed<{ data: CheckoutQuote[]; discount?: AppliedDiscount | null }>(
    `/api/entities/${ulid}/checkout-quotes${query}`
  );
  return { quotes: res.data, discount: res.discount ?? null };
}

/** Jadwalkan downgrade akhir periode (keputusan user 2026-12-09 poin 1). */
export async function scheduleDowngrade(ulid: string, planUlid: string): Promise<EntitySubscription> {
  const res = await apiFetchAuthed<ApiResource<EntitySubscription>>(
    `/api/entities/${ulid}/subscription/downgrade`,
    { method: "POST", body: { plan: planUlid } }
  );
  return res.data;
}

/** Batalkan downgrade terjadwal — NO-OP di server kalau tidak ada. */
export async function cancelScheduledDowngrade(ulid: string): Promise<EntitySubscription> {
  const res = await apiFetchAuthed<ApiResource<EntitySubscription>>(
    `/api/entities/${ulid}/subscription/downgrade`,
    { method: "DELETE" }
  );
  return res.data;
}

export async function getSubscriptionHistory(
  ulid: string,
  page = 1
): Promise<ApiCollection<SubscriptionHistoryEntry>> {
  return apiFetchAuthed<ApiCollection<SubscriptionHistoryEntry>>(
    `/api/entities/${ulid}/subscription/history?page=${page}`
  );
}

export async function listEntityInvoices(ulid: string, page = 1): Promise<ApiCollection<Invoice>> {
  return apiFetchAuthed<ApiCollection<Invoice>>(`/api/entities/${ulid}/invoices?page=${page}`);
}

export async function getInvoice(invoiceUlid: string): Promise<Invoice> {
  const res = await apiFetchAuthed<ApiResource<Invoice>>(`/api/invoices/${invoiceUlid}`);
  return res.data;
}
