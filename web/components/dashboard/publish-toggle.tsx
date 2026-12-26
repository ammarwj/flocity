"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import { toast } from "sonner";
import { ConfirmEmailDialog } from "@/components/auth/confirm-email-dialog";
import { Button } from "@/components/ui/button";
import {
  publishEntityAction,
  unpublishEntityAction,
} from "@/app/dashboard/entitas/[ulid]/actions";

/**
 * Tombol publikasikan/batalkan publikasi. Gated PROAKTIF: dirender hanya
 * kalau `canPublish` true (dikirim dari `EntityResource.can_publish`,
 * CLAUDE.md "klien tidak menyusun ulang aturan server") — disembunyikan,
 * bukan disable, karena kontrol yang hanya bisa menjawab 403 "mengundang
 * klik yang tidak berguna" (skill design-system §Garis yang dipegang).
 * 403 reaktif tetap ditangkap kalau server menolak meski tombol tampil
 * (misal izin dicabut di tab lain).
 *
 * Nama aksi konsisten: "Publikasikan" → toast "Dipublikasikan",
 * "Batalkan publikasi" → toast "Publikasi dibatalkan".
 */
export function PublishToggle({
  ulid,
  isPublished,
  email,
}: {
  ulid: string;
  isPublished: boolean;
  email: string;
}) {
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const [needsEmail, setNeedsEmail] = useState(false);

  async function handleClick() {
    setPending(true);
    try {
      if (isPublished) {
        await unpublishEntityAction(ulid);
        toast.success("Publikasi dibatalkan");
      } else {
        const result = await publishEntityAction(ulid);
        if (!result.ok) {
          setNeedsEmail(true);
          return;
        }
        toast.success("Dipublikasikan");
      }
      router.refresh();
    } catch {
      toast.error(
        isPublished ? "Gagal membatalkan publikasi. Coba lagi." : "Gagal mempublikasikan. Coba lagi."
      );
    } finally {
      setPending(false);
    }
  }

  return (
    <>
      <Button
        variant={isPublished ? "outline" : "accent"}
        size="lg"
        disabled={pending}
        onClick={handleClick}
      >
        {pending ? "Memproses..." : isPublished ? "Batalkan Publikasi" : "Publikasikan"}
      </Button>
      <ConfirmEmailDialog email={email} open={needsEmail} onOpenChange={setNeedsEmail} />
    </>
  );
}
