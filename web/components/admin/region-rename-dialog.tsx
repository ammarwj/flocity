"use client";

import { useActionState, useEffect, useState } from "react";
import { toast } from "sonner";
import { PencilIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/field-error";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { updateRegionNameAction } from "@/app/admin/wilayah/actions";
// Nilai awal dari modul BIASA, bukan berkas `"use server"`: lihat
// `form-state.ts` untuk alasannya.
import { initialRegionFormState } from "@/app/admin/wilayah/form-state";
import type { RegionLevel } from "@/lib/api/admin-types";

/**
 * Ubah nama satu baris wilayah dari daftar. Tidak ada hapus: API tidak
 * menyediakan DELETE untuk data wilayah. 403 (tanpa `regions.manage`)
 * tampil sebagai pesan di dialog, bukan disembunyikan di depan: web tidak
 * tahu izin per-anggota, dan API tetap gerbangnya.
 */
export function RegionRenameDialog({
  level,
  levelLabel,
  code,
  name,
}: {
  level: RegionLevel;
  levelLabel: string;
  code: string;
  name: string;
}) {
  const [open, setOpen] = useState(false);
  const [state, formAction, pending] = useActionState(
    updateRegionNameAction.bind(null, level, code),
    initialRegionFormState
  );

  useEffect(() => {
    if (!state.success) return;
    toast.success("Nama wilayah diubah");
    queueMicrotask(() => setOpen(false));
  }, [state]);

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger
        render={
          <Button
            variant="outline"
            size="sm"
            className="min-h-11"
            aria-label={`Ubah nama ${name}`}
          />
        }
      >
        <PencilIcon />
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Ubah nama {levelLabel.toLowerCase()}</DialogTitle>
          <DialogDescription>
            Kode {code} tidak berubah. Nama baru langsung dipakai di pemilih
            lokasi entitas dan direktori.
          </DialogDescription>
        </DialogHeader>

        <form action={formAction} className="flex flex-col gap-4">
          {state.message && (
            <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
              {state.message}
            </p>
          )}

          <div>
            <Label htmlFor={`region-name-${code}`}>Nama</Label>
            <Input
              id={`region-name-${code}`}
              name="name"
              required
              defaultValue={name}
              className="mt-2"
              aria-invalid={Boolean(state.errors.name)}
            />
            <FieldError messages={state.errors.name} />
          </div>

          <DialogFooter className="-mx-0 -mb-0 rounded-none border-0 bg-transparent p-0">
            <Button type="submit" disabled={pending}>
              {pending ? "Menyimpan..." : "Simpan"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
