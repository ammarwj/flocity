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
import { createFeatureAction, updateFeatureAction } from "@/app/admin/paket/actions";
import { initialFeatureFormState } from "@/app/admin/paket/form-state";
import type { AdminFeature } from "@/lib/api/admin-types";

/**
 * Katalog feature key — terpisah dari batas per paket (`PlanFeaturesEditor`).
 * Ini menambah/mengubah KEY yang tersedia untuk dipasang ke paket mana pun;
 * nilainya per paket diatur di dialog Fitur pada baris paket.
 *
 * `key` hanya muncul di mode `create` — API tidak menerima perubahan key
 * (docblock `UpdateFeatureRequest`), jadi field itu disembunyikan di mode
 * `edit`, bukan ditampilkan lalu ditolak server (CLAUDE.md "kontrol yang
 * hanya bisa menjawab 422 disembunyikan, bukan dikelabukan").
 */
export function FeatureFormDialog({
  mode,
  feature,
}: {
  mode: "create" | "edit";
  feature?: AdminFeature;
}) {
  const [open, setOpen] = useState(false);
  const action = mode === "create" ? createFeatureAction : updateFeatureAction.bind(null, feature!.id);
  const [state, formAction, pending] = useActionState(action, initialFeatureFormState);

  useEffect(() => {
    if (!state.success) return;
    toast.success(mode === "create" ? "Fitur ditambahkan" : "Tersimpan");
    queueMicrotask(() => setOpen(false));
  }, [state.success, mode]);

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger
        render={
          mode === "create" ? (
            <Button variant="outline" />
          ) : (
            <Button
              variant="outline"
              size="sm"
              className="min-h-11"
              aria-label={`Ubah fitur ${feature?.name}`}
            />
          )
        }
      >
        {mode === "create" ? (
          <>
            <PlusIcon />
            Tambah fitur
          </>
        ) : (
          <PencilIcon />
        )}
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{mode === "create" ? "Tambah fitur" : `Ubah ${feature?.name}`}</DialogTitle>
          <DialogDescription>
            Fitur yang ditambahkan di sini bisa dipasang ke paket mana pun lewat tombol
            Fitur pada baris paket.
          </DialogDescription>
        </DialogHeader>

        <form action={formAction} className="flex flex-col gap-4">
          {state.message && (
            <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
              {state.message}
            </p>
          )}

          {mode === "create" && (
            <div>
              <Label htmlFor="key">Kunci fitur</Label>
              <Input
                id="key"
                name="key"
                required
                placeholder="gallery_max_photos"
                className="mt-2"
                aria-invalid={Boolean(state.errors.key)}
              />
              <FieldError messages={state.errors.key} />
              <p className="mt-1.5 text-fc-body-sm text-fc-muted">
                Kunci teknis, tidak tampil ke pelanggan. Tidak bisa diubah sesudah dibuat.
              </p>
            </div>
          )}

          <div>
            <Label htmlFor="name">Nama fitur</Label>
            <Input
              id="name"
              name="name"
              required
              defaultValue={feature?.name}
              className="mt-2"
              placeholder="Jumlah foto galeri"
              aria-invalid={Boolean(state.errors.name)}
            />
            <FieldError messages={state.errors.name} />
          </div>

          <div>
            <Label htmlFor="type">Jenis</Label>
            <Select
              name="type"
              defaultValue={feature?.type ?? "limit"}
              items={[
                { value: "limit", label: "Batas angka" },
                { value: "boolean", label: "Aktif / nonaktif" },
              ]}
            >
              <SelectTrigger id="type" className="mt-2 w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="limit">Batas angka</SelectItem>
                <SelectItem value="boolean">Aktif / nonaktif</SelectItem>
              </SelectContent>
            </Select>
            <FieldError messages={state.errors.type} />
          </div>

          <div>
            <Label htmlFor="unit">Satuan (opsional)</Label>
            <Input
              id="unit"
              name="unit"
              defaultValue={feature?.unit ?? ""}
              className="mt-2"
              placeholder="foto"
              aria-invalid={Boolean(state.errors.unit)}
            />
            <FieldError messages={state.errors.unit} />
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
