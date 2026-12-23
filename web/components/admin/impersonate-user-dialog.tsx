"use client";

import { useState } from "react";
import { LogInIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";

/**
 * "Masuk sebagai" dari /admin/pengguna (keputusan user 2026-12-23).
 * Dirender hanya untuk baris ber-`can_impersonate`; gate sesungguhnya
 * `UserPolicy::impersonate` di API, dan pesannya tampil di dialog ini kalau
 * keadaan akun berubah sejak daftar dimuat.
 *
 * Dialog menyebut tiga konsekuensi sebelum tombol ditekan, karena ketiganya
 * tidak terlihat dari luar: siapa yang tercatat, apa yang tidak bisa
 * dilakukan, dan bahwa muat ulang tidak membawa kembali ke akun admin.
 */
export function ImpersonateUserDialog({
  ulid,
  name,
  email,
}: {
  ulid: string;
  name: string;
  email: string;
}) {
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function handleConfirm() {
    setPending(true);
    setError(null);
    try {
      const res = await fetch(`/api/admin/users/${encodeURIComponent(ulid)}/impersonate`, {
        method: "POST",
      });
      const body = (await res.json()) as { ok: boolean; message?: string; redirectTo?: string };
      if (body.ok && body.redirectTo) {
        // Navigasi penuh: tidak ada komponen admin yang tersisa di memori.
        window.location.assign(body.redirectTo);
        return;
      }
      setError(body.message ?? "Belum berhasil masuk. Coba lagi.");
    } catch {
      setError("Belum berhasil masuk. Periksa koneksi, lalu coba lagi.");
    }
    setPending(false);
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setOpen(next);
        if (!next) setError(null);
      }}
    >
      <DialogTrigger render={<Button variant="outline" size="sm" className="min-h-11" />}>
        <LogInIcon />
        Masuk sebagai
      </DialogTrigger>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Masuk sebagai {name}?</DialogTitle>
          <DialogDescription>
            Anda akan memakai dashboard <span className="break-all">{email}</span> persis seperti
            pemiliknya, tanpa kata sandinya.
          </DialogDescription>
        </DialogHeader>

        <ul className="flex list-disc flex-col gap-2 pl-5 text-fc-body text-fc-ink-soft marker:text-fc-muted">
          <li>Setiap perubahan berlaku untuk akun ini dan tercatat di audit log atas nama Anda.</li>
          <li>Kata sandi akun ini tidak bisa diganti selama Anda masuk sebagai dia.</li>
          <li>
            Memuat ulang halaman tidak mengembalikan Anda ke akun admin. Tekan{" "}
            <span className="font-semibold text-fc-ink">Kembali ke akun admin</span> di bagian atas
            dashboard.
          </li>
        </ul>

        {error && (
          <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
            {error}
          </p>
        )}

        <DialogFooter>
          <DialogClose render={<Button variant="outline" disabled={pending} />}>Batal</DialogClose>
          <Button onClick={handleConfirm} disabled={pending}>
            {pending ? "Membuka akun…" : "Masuk sebagai pengguna ini"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
