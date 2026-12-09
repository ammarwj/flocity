"use client";

import { useState } from "react";
import { toast } from "sonner";
import { CheckIcon, XIcon, PauseIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { decideVerificationAction } from "@/app/admin/verifikasi/actions";

/**
 * Keputusan verifikasi — murni PRD §8.4: officer memutuskan dari
 * dokumen, tidak ada jalur paket di sini sama sekali (tidak dibaca,
 * tidak ditampilkan). Tombol menyebut keputusan apa adanya
 * ("Setujui" → status verified), bukan label generik "Submit".
 */
export function VerificationDecision({
  entityUlid,
  status,
}: {
  entityUlid: string;
  status: string;
}) {
  const [pending, setPending] = useState<string | null>(null);

  async function decide(decision: "verified" | "rejected" | "suspended" | "pending") {
    setPending(decision);
    const result = await decideVerificationAction(entityUlid, decision);
    setPending(null);

    if (!result.success) {
      toast.error(result.message ?? "Gagal memperbarui keputusan verifikasi.");
      return;
    }
    toast.success(
      decision === "verified"
        ? "Entitas diverifikasi"
        : decision === "rejected"
          ? "Pengajuan ditolak"
          : decision === "suspended"
            ? "Verifikasi ditangguhkan"
            : "Dikembalikan ke status menunggu"
    );
  }

  return (
    <div className="flex flex-wrap gap-1.5">
      {status !== "verified" && (
        <Button
          type="button"
          size="sm"
          variant="outline"
          disabled={pending !== null}
          onClick={() => decide("verified")}
        >
          <CheckIcon />
          Setujui
        </Button>
      )}
      {status !== "rejected" && (
        <Button
          type="button"
          size="sm"
          variant="outline"
          disabled={pending !== null}
          onClick={() => decide("rejected")}
        >
          <XIcon />
          Tolak
        </Button>
      )}
      {status === "verified" && (
        <Button
          type="button"
          size="sm"
          variant="outline"
          disabled={pending !== null}
          onClick={() => decide("suspended")}
        >
          <PauseIcon />
          Tangguhkan
        </Button>
      )}
    </div>
  );
}
