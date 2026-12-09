"use client";

import { useActionState, useEffect, useState } from "react";
import { toast } from "sonner";
import { PlusIcon, PencilIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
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
import { createPlanAction, updatePlanAction } from "@/app/admin/paket/actions";
// Nilai awal datang dari modul BIASA, bukan dari berkas `"use server"` —
// lihat alasannya di `form-state.ts`.
import { initialPlanFormState } from "@/app/admin/paket/form-state";
import type { AdminPlan } from "@/lib/api/admin-types";

/**
 * Form paket terpusat di satu dialog — dipakai untuk BUAT dan UBAH.
 * Fitur/batas TIDAK ada di sini — itu `PlanFeaturesEditor`, dialog
 * terpisah lewat `PUT .../features` (endpoint berbeda, bentuk payload
 * berbeda). Harga, nama, dan status semuanya dari admin lewat form ini,
 * nol hardcode (PRD §2.2 aturan 4).
 */
export function PlanFormDialog({
  mode,
  plan,
}: {
  mode: "create" | "edit";
  plan?: AdminPlan;
}) {
  const [open, setOpen] = useState(false);
  const action = mode === "create" ? createPlanAction : updatePlanAction.bind(null, plan!.id);
  const [state, formAction, pending] = useActionState(action, initialPlanFormState);
  const [wantsDefault, setWantsDefault] = useState(plan?.is_default ?? false);

  useEffect(() => {
    if (!state.success) return;
    toast.success(mode === "create" ? "Paket ditambahkan" : "Tersimpan");
    queueMicrotask(() => setOpen(false));
  }, [state.success, mode]);

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger
        render={
          mode === "create" ? (
            <Button variant="accent" />
          ) : (
            <Button
              variant="outline"
              size="sm"
              className="min-h-11"
              aria-label={`Ubah paket ${plan?.name}`}
            />
          )
        }
      >
        {mode === "create" ? (
          <>
            <PlusIcon />
            Tambah Paket
          </>
        ) : (
          <PencilIcon />
        )}
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{mode === "create" ? "Tambah Paket" : `Ubah ${plan?.name}`}</DialogTitle>
          <DialogDescription>
            Harga dan nama paket tampil langsung ke publik di halaman Paket.
            Atur batas fitur paket ini secara terpisah lewat tombol Fitur.
          </DialogDescription>
        </DialogHeader>

        <form action={formAction} className="flex max-h-[70vh] flex-col gap-4 overflow-y-auto pr-1">
          {state.message && (
            <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
              {state.message}
            </p>
          )}

          <div>
            <Label htmlFor="name">Nama paket</Label>
            <Input
              id="name"
              name="name"
              required
              defaultValue={plan?.name}
              className="mt-2"
              aria-invalid={Boolean(state.errors.name)}
            />
            <FieldError messages={state.errors.name} />
          </div>

          <div>
            <Label htmlFor="slug">Slug</Label>
            <Input
              id="slug"
              name="slug"
              required
              defaultValue={plan?.slug}
              className="mt-2"
              aria-invalid={Boolean(state.errors.slug)}
            />
            <FieldError messages={state.errors.slug} />
          </div>

          <div>
            <Label htmlFor="description">Deskripsi</Label>
            <Textarea
              id="description"
              name="description"
              defaultValue={plan?.description ?? ""}
              className="mt-2"
              aria-invalid={Boolean(state.errors.description)}
            />
            <FieldError messages={state.errors.description} />
          </div>

          <div className="grid grid-cols-2 gap-4">
            <div>
              <Label htmlFor="price_monthly">Harga / bulan (Rp)</Label>
              <Input
                id="price_monthly"
                name="price_monthly"
                type="number"
                min={0}
                required
                defaultValue={plan?.price_monthly ?? 0}
                className="mt-2"
                aria-invalid={Boolean(state.errors.price_monthly)}
              />
              <FieldError messages={state.errors.price_monthly} />
            </div>
            <div>
              <Label htmlFor="price_yearly">Harga / tahun (Rp)</Label>
              <Input
                id="price_yearly"
                name="price_yearly"
                type="number"
                min={0}
                defaultValue={plan?.price_yearly ?? ""}
                className="mt-2"
                aria-invalid={Boolean(state.errors.price_yearly)}
              />
              <FieldError messages={state.errors.price_yearly} />
              <p className="mt-1.5 text-fc-body-sm text-fc-muted">
                Diisi bebas — tidak dihitung otomatis dari harga bulanan.
              </p>
            </div>
          </div>

          <div>
            <Label htmlFor="sort_order">Urutan tampil</Label>
            <Input
              id="sort_order"
              name="sort_order"
              type="number"
              min={0}
              defaultValue={plan?.sort_order ?? 0}
              className="mt-2"
              aria-invalid={Boolean(state.errors.sort_order)}
            />
            <FieldError messages={state.errors.sort_order} />
          </div>

          <div className="flex items-start gap-2">
            <input
              id="is_active"
              name="is_active"
              type="checkbox"
              defaultChecked={plan?.is_active ?? true}
              className="mt-1 size-5 rounded border-fc-line accent-fc-primary"
            />
            <div>
              <Label htmlFor="is_active">Aktif — tampil di daftar paket publik</Label>
              <p className="mt-1 text-fc-body-sm text-fc-muted">
                Menonaktifkan bukan mencabut layanan: pelanggan yang sudah berlangganan
                paket ini tetap mendapat fiturnya. Paket hanya hilang dari daftar untuk
                pelanggan baru.
              </p>
            </div>
          </div>

          <div className="flex items-start gap-2">
            <input
              id="is_default"
              name="is_default"
              type="checkbox"
              defaultChecked={plan?.is_default ?? false}
              onChange={(e) => setWantsDefault(e.target.checked)}
              className="mt-1 size-5 rounded border-fc-line accent-fc-primary"
            />
            <div>
              <Label htmlFor="is_default">Jadikan paket default</Label>
              <p className="mt-1 text-fc-body-sm text-fc-muted">
                Hanya satu paket boleh jadi default — paket inilah yang didapat entitas
                tanpa langganan aktif. Menyalakan ini akan mematikannya di paket yang
                sebelumnya default, dalam satu langkah.
              </p>
              {wantsDefault && !plan?.is_default && (
                <p className="mt-1.5 text-fc-body-sm text-fc-danger-cta">
                  Paket default saat ini akan berhenti menjadi default.
                </p>
              )}
            </div>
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
