"use client";

import { useRouter, useSearchParams } from "next/navigation";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";

/**
 * Filter status di `/admin/laporan-layanan` — pola sama dengan
 * `PublicServiceFilters`. Default "Menunggu" bukan "Semua status": itu
 * yang perlu dibaca admin paling dulu, sama alasan `/admin/layanan`
 * default urut layanan belum-diverifikasi paling atas.
 */
export function PublicServiceReportFilters() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const status = searchParams.get("status") ?? "pending";

  function navigate(nextStatus: string) {
    const params = new URLSearchParams();
    if (nextStatus) params.set("status", nextStatus);
    router.push(`/admin/laporan-layanan${params.toString() ? `?${params}` : ""}`);
  }

  return (
    <Select
      value={status}
      onValueChange={(v) => navigate(v ?? "")}
      items={[
        { value: "pending", label: "Menunggu" },
        { value: "resolved", label: "Selesai" },
        { value: "rejected", label: "Ditolak" },
        { value: "", label: "Semua status" },
      ]}
    >
      <SelectTrigger aria-label="Filter status laporan" className="w-full sm:w-56">
        <SelectValue placeholder="Semua status" />
      </SelectTrigger>
      <SelectContent>
        <SelectItem value="pending">Menunggu</SelectItem>
        <SelectItem value="resolved">Selesai</SelectItem>
        <SelectItem value="rejected">Ditolak</SelectItem>
        <SelectItem value="">Semua status</SelectItem>
      </SelectContent>
    </Select>
  );
}
