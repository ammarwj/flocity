"use client";

import { useActionState, useEffect, useState } from "react";
import { toast } from "sonner";
import { PlusIcon, PencilIcon } from "lucide-react";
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
import {
  createPublicServiceCategoryAction,
  updatePublicServiceCategoryAction,
} from "@/app/admin/layanan/kategori/actions";
// Nilai awal datang dari modul BIASA, bukan dari berkas `"use server"` —
// lihat alasannya di `form-state.ts`.
import { initialPublicServiceCategoryFormState } from "@/app/admin/layanan/kategori/form-state";
import type { PublicServiceCategory } from "@/lib/api/types";

/**
 * Form kategori layanan publik — BUAT dan UBAH di satu dialog, pola
 * sama dengan `CategoryFormDialog` (kategori entitas). Tidak ada
 * `parent`: kategori layanan publik tidak hierarkis (ERD §7, berbeda
 * dari kategori entitas). `is_emergency` adalah satu-satunya cara
 * halaman darurat mengenali kategori darurat (docs/phase3-progress.md
 * §0.8) — bukan dicocokkan dari slug di kode manapun.
 */
export function PublicServiceCategoryFormDialog({
  mode,
  category,
}: {
  mode: "create" | "edit";
  category?: PublicServiceCategory;
}) {
  const [open, setOpen] = useState(false);
  const action =
    mode === "create"
      ? createPublicServiceCategoryAction
      : updatePublicServiceCategoryAction.bind(null, category!.slug);
  const [state, formAction, pending] = useActionState(action, initialPublicServiceCategoryFormState);

  useEffect(() => {
    if (!state.success) return;
    toast.success(mode === "create" ? "Kategori ditambahkan" : "Tersimpan");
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
              aria-label={`Ubah kategori ${category?.name}`}
            />
          )
        }
      >
        {mode === "create" ? (
          <>
            <PlusIcon />
            Tambah Kategori
          </>
        ) : (
          <PencilIcon />
        )}
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{mode === "create" ? "Tambah Kategori" : `Ubah ${category?.name}`}</DialogTitle>
          <DialogDescription>
            Dipakai halaman `/layanan` dan halaman darurat. Tandai &quot;Kategori darurat&quot;
            supaya layanannya ikut muncul di `/layanan/darurat`.
          </DialogDescription>
        </DialogHeader>

        <form action={formAction} className="flex flex-col gap-4">
          {state.message && (
            <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
              {state.message}
            </p>
          )}

          <div>
            <Label htmlFor="name">Nama</Label>
            <Input
              id="name"
              name="name"
              required
              defaultValue={category?.name}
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
              defaultValue={category?.slug}
              className="mt-2"
              aria-invalid={Boolean(state.errors.slug)}
            />
            <FieldError messages={state.errors.slug} />
          </div>

          <div>
            <Label htmlFor="icon">Ikon</Label>
            <Input
              id="icon"
              name="icon"
              placeholder="ambulance"
              defaultValue={category?.icon ?? ""}
              className="mt-2"
              aria-invalid={Boolean(state.errors.icon)}
            />
            <FieldError messages={state.errors.icon} />
            <p className="mt-1.5 text-fc-body-sm text-fc-muted">
              Nama ikon lucide-react (kebab-case), dipetakan `lib/icons.ts`.
            </p>
          </div>

          <div>
            <Label htmlFor="sort_order">Urutan tampil</Label>
            <Input
              id="sort_order"
              name="sort_order"
              type="number"
              min={0}
              defaultValue={category?.sort_order ?? 0}
              className="mt-2"
              aria-invalid={Boolean(state.errors.sort_order)}
            />
            <FieldError messages={state.errors.sort_order} />
          </div>

          {/*
            `<label>` membungkus kotak + teks — target sentuh ≥44px butuh
            AREA klik setinggi itu, bukan hanya kotak centang 20px (lihat
            alasan yang sama di `public-service-form.tsx`).
          */}
          <label htmlFor="is_emergency" className="flex min-h-11 cursor-pointer items-center gap-2">
            <input
              id="is_emergency"
              name="is_emergency"
              type="checkbox"
              defaultChecked={category?.is_emergency ?? false}
              className="size-5 rounded border-fc-line accent-fc-primary"
            />
            <span className="text-fc-body-sm text-fc-ink">
              Kategori darurat — tampil di halaman darurat
            </span>
          </label>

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
