"use client";

import { useState } from "react";
import { ChangeEmailForm } from "@/components/auth/change-email";
import { ResendVerificationButton } from "@/components/auth/resend-verification-button";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";

/** Muncul saat API menolak publikasi karena email belum dikonfirmasi. */
export function ConfirmEmailDialog({
  email,
  open,
  onOpenChange,
}: {
  email: string;
  open: boolean;
  onOpenChange: (open: boolean) => void;
}) {
  const [changing, setChanging] = useState(false);

  function handleOpenChange(next: boolean) {
    if (!next) setChanging(false);
    onOpenChange(next);
  }

  return (
    <Dialog open={open} onOpenChange={handleOpenChange}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{changing ? "Ganti email" : "Konfirmasi email dulu"}</DialogTitle>
          <DialogDescription>
            {changing
              ? "Tautan konfirmasi akan dikirim ke alamat yang baru."
              : `Buka tautan yang dikirim ke ${email}, lalu publikasikan lagi. Profil Anda tetap tersimpan sebagai draf.`}
          </DialogDescription>
        </DialogHeader>
        {changing ? (
          <ChangeEmailForm onDone={() => setChanging(false)} />
        ) : (
          <div className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-3">
            <ResendVerificationButton key={email} />
            <Button variant="link" className="px-3" onClick={() => setChanging(true)}>
              Ganti email
            </Button>
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}
