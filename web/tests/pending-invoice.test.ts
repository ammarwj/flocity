import { describe, expect, it } from "vitest";
import type { Invoice } from "@/lib/api/types";
import { findPayableInvoice } from "@/lib/pending-invoice";

const now = Date.parse("2026-12-26T10:00:00Z");
const invoice = (id: string, status: string, due_at: string) => ({ id, status, due_at }) as Invoice;

describe("findPayableInvoice", () => {
  it("memilih yang menunggu dan belum jatuh tempo, terbaru dulu", () => {
    const list = [
      invoice("lunas", "paid", "2026-12-27T10:00:00Z"),
      invoice("lewat", "pending", "2026-12-26T09:59:00Z"),
      invoice("baru", "pending", "2026-12-27T10:00:00Z"),
      invoice("lama", "pending", "2026-12-26T11:00:00Z"),
    ];
    expect(findPayableInvoice(list, now)?.id).toBe("baru");
    expect(findPayableInvoice(list.slice(0, 2), now)).toBeUndefined();
  });
});
