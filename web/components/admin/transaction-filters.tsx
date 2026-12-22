"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useState, type FormEvent } from "react";
import { SearchIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { INVOICE_STATUS_LABELS } from "@/components/dashboard/invoice-status-badge";

const STATUS_ITEMS = [
  { value: "", label: "Semua status" },
  ...Object.entries(INVOICE_STATUS_LABELS).map(([value, label]) => ({ value, label })),
];

/**
 * Filter `/admin/transaksi`: status + pencarian order id / transaction id.
 * Pola sama dengan `PublicServiceFilters` (state di URL, bukan di
 * komponen), jadi tautan hasil pencarian bisa dikirim ke staf lain.
 * Mengganti filter selalu kembali ke halaman 1.
 */
export function TransactionFilters() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const status = searchParams.get("status") ?? "";
  const [q, setQ] = useState(searchParams.get("q") ?? "");

  function navigate(next: { status?: string; q?: string }) {
    const params = new URLSearchParams();
    const nextStatus = next.status ?? status;
    const nextQ = (next.q ?? q).trim();
    if (nextStatus) params.set("status", nextStatus);
    if (nextQ) params.set("q", nextQ);
    router.push(`/admin/transaksi${params.toString() ? `?${params}` : ""}`);
  }

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    navigate({ q });
  }

  return (
    <div className="flex flex-wrap items-center gap-2.5">
      <form role="search" onSubmit={onSubmit} className="flex min-w-0 flex-1 basis-[22rem] gap-2.5">
        <div className="relative min-w-0 flex-1">
          <SearchIcon
            aria-hidden
            className="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-fc-muted"
          />
          <Input
            type="search"
            value={q}
            onChange={(event) => setQ(event.target.value)}
            placeholder="Order id atau ID trx"
            aria-label="Cari order id atau transaction id"
            className="h-11 pl-10"
          />
        </div>
        <Button type="submit" variant="outline">
          Cari
        </Button>
      </form>

      <Select value={status} onValueChange={(v) => navigate({ status: v ?? "" })} items={STATUS_ITEMS}>
        <SelectTrigger aria-label="Filter status" className="w-full sm:w-52">
          <SelectValue placeholder="Semua status" />
        </SelectTrigger>
        <SelectContent>
          {STATUS_ITEMS.map((item) => (
            <SelectItem key={item.value} value={item.value}>
              {item.label}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
    </div>
  );
}
