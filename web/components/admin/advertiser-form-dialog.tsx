"use client";

import { useActionState, useEffect, useState } from "react";
import { toast } from "sonner";
import { PencilIcon, PlusIcon, TrashIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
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
import {
  createAdvertiserAction,
  deleteAdvertiserAction,
  updateAdvertiserAction,
} from "@/app/admin/iklan/pengiklan/actions";
// Nilai awal dari modul BIASA, bukan dari berkas `"use server"` — lihat form-state.ts.
import { initialAdvertiserFormState } from "@/app/admin/iklan/pengiklan/form-state";
import type { AdminAdvertiser } from "@/lib/api/admin-types";

/**
 * Buat/ubah pengiklan di satu dialog (pola `CategoryFormDialog`).
 * `contact` memuat data pribadi — hanya empat kolom tertutup yang
 * diterima API, dan nilainya tidak pernah tampil di halaman publik.
 */
export function AdvertiserFormDialog({
  mode,
  advertiser,
}: {
  mode: "create" | "edit";
  advertiser?: AdminAdvertiser;
}) {
  const [open, setOpen] = useState(false);
  const action =
    mode === "create" ? createAdvertiserAction : updateAdvertiserAction.bind(null, advertiser!.ulid);
  const [state, formAction, pending] = useActionState(action, initialAdvertiserFormState);

  useEffect(() => {
    if (!state.success) return;
    toast.success(mode === "create" ? "Pengiklan ditambahkan" : "Tersimpan");
    queueMicrotask(() => setOpen(false));
  }, [state.success, mode]);

  const contact = advertiser?.contact;

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger
        render={
          mode === "create" ? (
            <Button variant="outline" />
          ) : (
            <Button variant="outline" size="sm" className="min-h-11" aria-label={`Ubah pengiklan ${advertiser?.name}`} />
          )
        }
      >
        {mode === "create" ? (
          <>
            <PlusIcon />
            Tambah Pengiklan
          </>
        ) : (
          <PencilIcon />
        )}
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{mode === "create" ? "Tambah Pengiklan" : `Ubah ${advertiser?.name}`}</DialogTitle>
          <DialogDescription>
            Data kontak hanya dilihat admin iklan dan tidak tampil di halaman publik.
          </DialogDescription>
        </DialogHeader>

        <form action={formAction} className="flex flex-col gap-4">
          {state.message && (
            <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
              {state.message}
            </p>
          )}

          <div>
            <Label htmlFor="advertiser-name">Nama pengiklan</Label>
            <Input
              id="advertiser-name"
              name="name"
              required
              maxLength={150}
              defaultValue={advertiser?.name}
              className="mt-2"
              aria-invalid={Boolean(state.errors.name)}
            />
            <FieldError messages={state.errors.name} />
          </div>

          <div>
            <Label htmlFor="contact_name">Nama kontak</Label>
            <Input
              id="contact_name"
              name="contact_name"
              maxLength={150}
              defaultValue={contact?.name ?? ""}
              className="mt-2"
              aria-invalid={Boolean(state.errors.contact_name)}
            />
            <FieldError messages={state.errors.contact_name} />
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <Label htmlFor="contact_phone">Telepon</Label>
              <Input
                id="contact_phone"
                name="contact_phone"
                type="tel"
                maxLength={30}
                defaultValue={contact?.phone ?? ""}
                className="mt-2"
                aria-invalid={Boolean(state.errors.contact_phone)}
              />
              <FieldError messages={state.errors.contact_phone} />
            </div>
            <div>
              <Label htmlFor="contact_email">Email</Label>
              <Input
                id="contact_email"
                name="contact_email"
                type="email"
                maxLength={255}
                defaultValue={contact?.email ?? ""}
                className="mt-2"
                aria-invalid={Boolean(state.errors.contact_email)}
              />
              <FieldError messages={state.errors.contact_email} />
            </div>
          </div>

          <div>
            <Label htmlFor="contact_notes">Catatan</Label>
            <Textarea
              id="contact_notes"
              name="contact_notes"
              maxLength={1000}
              defaultValue={contact?.notes ?? ""}
              className="mt-2"
              aria-invalid={Boolean(state.errors.contact_notes)}
            />
            <FieldError messages={state.errors.contact_notes} />
          </div>

          <label className="inline-flex min-h-11 cursor-pointer items-center gap-2 text-fc-body text-fc-ink">
            <input
              type="checkbox"
              name="is_active"
              defaultChecked={advertiser?.is_active ?? true}
              className="size-4 accent-fc-primary"
            />
            Aktif
          </label>

          <DialogFooter className="-mx-0 -mb-0 rounded-none border-0 bg-transparent p-0">
            <Button type="button" variant="outline" disabled={pending} onClick={() => setOpen(false)}>
              Batal
            </Button>
            <Button type="submit" disabled={pending}>
              {pending ? "Menyimpan..." : mode === "create" ? "Tambah pengiklan" : "Simpan"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

/**
 * Hanya dirender untuk pengiklan tanpa iklan (pemanggil membaca
 * `advertisements_count`). Pengiklan yang pernah punya iklan — termasuk
 * yang sudah dihapus — tetap ditolak API dengan 422; pesannya
 * ditampilkan, bukan ditelan.
 */
export function DeleteAdvertiserButton({ ulid, name }: { ulid: string; name: string }) {
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);

  async function handleConfirm() {
    setPending(true);
    const result = await deleteAdvertiserAction(ulid);
    setPending(false);
    if (result.message) toast.error(result.message);
    else toast.success("Dihapus");
    setOpen(false);
  }

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger
        render={<Button type="button" variant="outline" size="sm" className="min-h-11" aria-label={`Hapus pengiklan ${name}`} />}
      >
        <TrashIcon />
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Hapus {name}?</DialogTitle>
          <DialogDescription>
            Pengiklan yang pernah punya iklan tidak bisa dihapus; nonaktifkan saja lewat tombol ubah.
          </DialogDescription>
        </DialogHeader>
        <DialogFooter className="-mx-0 -mb-0 rounded-none border-0 bg-transparent p-0">
          <Button type="button" variant="outline" disabled={pending} onClick={() => setOpen(false)}>
            Batal
          </Button>
          <Button type="button" variant="danger" disabled={pending} onClick={handleConfirm}>
            {pending ? "Menghapus..." : "Hapus"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
