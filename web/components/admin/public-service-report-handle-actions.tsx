"use client";

import { useState } from "react";
import { toast } from "sonner";
import { CheckIcon, XIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { handlePublicServiceReportAction } from "@/app/admin/laporan-layanan/actions";
import type { PublicServiceReportStatus } from "@/lib/api/admin-types";

/**
 * Tindak laporan — `resolved`/`rejected` (docs/phase3-progress.md
 * Tahap 6). Pola panggilan sama dengan `VerificationDecision`: Server
 * Action dipanggil LANGSUNG dari `onClick`, `admin_note` dibaca dari
 * state lokal sebelum dikirim. Tombol untuk status yang SEDANG aktif
 * disembunyikan (sama pola `status !== 'verified'`) — laporan BISA
 * ditindak ulang (server tidak mengunci keputusan sebelumnya,
 * `PublicServiceReportService::handle()` tidak menolak status final),
 * jadi tombol untuk keputusan SEBALIKNYA tetap tersedia untuk
 * mengoreksi tindakan yang salah pilih.
 *
 * TIDAK ADA tombol yang menulis ke `public_services` di sini — itu
 * invarian paling keras di tahap ini, lihat halaman pemanggil.
 */
export function PublicServiceReportHandleActions({
  ulid,
  status,
}: {
  ulid: string;
  status: PublicServiceReportStatus;
}) {
  const [adminNote, setAdminNote] = useState("");
  const [pending, setPending] = useState<"resolved" | "rejected" | null>(null);
  const [forbidden, setForbidden] = useState<string | null>(null);

  async function decide(decision: "resolved" | "rejected") {
    setPending(decision);
    setForbidden(null);
    const result = await handlePublicServiceReportAction(ulid, decision, adminNote.trim() || null);
    setPending(null);

    if (!result.success) {
      setForbidden(result.message ?? "Gagal menindak laporan.");
      return;
    }
    toast.success(decision === "resolved" ? "Ditandai selesai" : "Laporan ditolak");
  }

  return (
    <div className="flex flex-col gap-4 rounded-card border border-fc-line bg-fc-surface p-6 shadow-fc-card">
      <h2 className="text-fc-h3 font-semibold text-fc-ink">Tindak laporan</h2>

      <div>
        <Label htmlFor="admin_note">Catatan admin (opsional)</Label>
        <Textarea
          id="admin_note"
          rows={3}
          maxLength={1000}
          value={adminNote}
          onChange={(event) => setAdminNote(event.currentTarget.value)}
          placeholder="Alasan keputusan, untuk admin lain yang membaca laporan ini nanti."
          className="mt-2"
        />
      </div>

      {forbidden && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {forbidden}
        </p>
      )}

      <div className="flex flex-wrap items-center gap-2.5">
        {status !== "resolved" && (
          <Button type="button" disabled={pending !== null} onClick={() => decide("resolved")}>
            <CheckIcon />
            Tandai Selesai
          </Button>
        )}
        {status !== "rejected" && (
          <Button
            type="button"
            variant="outline"
            disabled={pending !== null}
            onClick={() => decide("rejected")}
          >
            <XIcon />
            Tolak Laporan
          </Button>
        )}
      </div>
    </div>
  );
}
