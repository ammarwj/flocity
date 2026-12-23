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
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { createCategoryAction, updateCategoryAction } from "@/app/admin/kategori/actions";
// Nilai awal datang dari modul BIASA, bukan dari berkas `"use server"` —
// lihat alasannya di `form-state.ts`.
import { initialCategoryFormState } from "@/app/admin/kategori/form-state";
import type { AdminCategory } from "@/lib/api/admin-types";

/**
 * Form kategori terpusat di satu dialog — dipakai untuk BUAT dan UBAH.
 * Kategori dinamis (PRD §5.2, CLAUDE.md "tidak ada daftar kategori
 * hardcode") sehingga ini satu-satunya jalan menambah kategori baru
 * tanpa deploy. `tint` diisi manual sebagai hex (bebas, dicatat sebagai
 * keputusan di laporan — skill design-system §1 memberi tabel tint
 * tetap untuk kategori SEEDED Phase 0, tapi kategori baru dari form ini
 * tidak otomatis masuk tabel itu; jatuh ke token default kalau dikosongkan).
 */
export function CategoryFormDialog({
  mode,
  category,
  categories,
}: {
  mode: "create" | "edit";
  category?: AdminCategory;
  categories: AdminCategory[];
}) {
  const [open, setOpen] = useState(false);
  const action =
    mode === "create" ? createCategoryAction : updateCategoryAction.bind(null, category!.slug);
  const [state, formAction, pending] = useActionState(action, initialCategoryFormState);

  useEffect(() => {
    if (!state.success) return;
    toast.success(mode === "create" ? "Kategori ditambahkan" : "Tersimpan");
    // Dijadwalkan ke microtask, bukan dipanggil langsung di body effect —
    // eslint `react-hooks` menolak `setState` sinkron di dalam efek
    // karena bisa memicu cascading render.
    queueMicrotask(() => setOpen(false));
  }, [state.success, mode]);

  const parentOptions = categories.filter((item) => item.slug !== category?.slug);

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger
        render={
          mode === "create" ? (
            <Button variant="accent" />
          ) : (
            // `min-h-11`: `size="sm"` tingginya 36px, di bawah batas
            // target sentuh ≥44px (CLAUDE.md). Padding horizontalnya
            // dibiarkan supaya tombol tetap ramping di dalam sel tabel.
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
            Tambah kategori
          </>
        ) : (
          <PencilIcon />
        )}
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{mode === "create" ? "Tambah kategori" : `Ubah ${category?.name}`}</DialogTitle>
          <DialogDescription>
            Kategori dipakai direktori publik dan filter pencarian. Nonaktifkan,
            jangan hapus, kategori yang sudah dipakai entitas.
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
            <Label htmlFor="parent">Kategori induk</Label>
            <Select
              name="parent"
              defaultValue={category?.parent ?? ""}
              items={[
                { value: "", label: "Tidak ada (kategori utama)" },
                ...parentOptions.map((item) => ({ value: item.slug, label: item.name })),
              ]}
            >
              <SelectTrigger id="parent" className="mt-2 w-full">
                <SelectValue placeholder="Tidak ada (kategori utama)" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="">Tidak ada (kategori utama)</SelectItem>
                {parentOptions.map((item) => (
                  <SelectItem key={item.slug} value={item.slug}>
                    {item.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <FieldError messages={state.errors.parent} />
          </div>

          <div>
            <Label htmlFor="tint">Tint (hex)</Label>
            <Input
              id="tint"
              name="tint"
              placeholder="#E3EDFA"
              defaultValue={category?.tint ?? ""}
              className="mt-2"
              aria-invalid={Boolean(state.errors.tint)}
            />
            <FieldError messages={state.errors.tint} />
          </div>

          <div>
            <Label htmlFor="icon">Ikon</Label>
            <Input
              id="icon"
              name="icon"
              placeholder="graduation-cap"
              defaultValue={category?.icon ?? ""}
              className="mt-2"
              aria-invalid={Boolean(state.errors.icon)}
            />
            <FieldError messages={state.errors.icon} />
            <p className="mt-1.5 text-fc-body-sm text-fc-muted">
              Nama ikon dari lucide.dev, huruf kecil dengan tanda hubung. Kosongkan
              kalau kategori tidak perlu ikon.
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

          <div className="flex items-center gap-2">
            <input
              id="is_active"
              name="is_active"
              type="checkbox"
              defaultChecked={category?.is_active ?? true}
              className="size-5 rounded border-fc-line accent-fc-primary"
            />
            <Label htmlFor="is_active">Aktif: tampil di direktori dan filter</Label>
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
