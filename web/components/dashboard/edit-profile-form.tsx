"use client";

import { useActionState, useEffect } from "react";
import { toast } from "sonner";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Button } from "@/components/ui/button";
import { FieldError } from "@/components/ui/field-error";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import type { Category, EntityDashboard } from "@/lib/api/types";
import { updateProfileAction, type UpdateProfileState } from "@/app/dashboard/entitas/[ulid]/profil/actions";

const initialState: UpdateProfileState = { errors: {}, message: null, success: false };

/**
 * Form edit profil — gated `can_edit` di halaman pemanggil (tidak di
 * sini; komponen ini sudah mengasumsikan izin edit ada). Nama aksi
 * konsisten: tombol "Simpan" → toast "Tersimpan".
 */
export function EditProfileForm({
  entity,
  categories,
}: {
  entity: EntityDashboard;
  categories: Category[];
}) {
  const action = updateProfileAction.bind(null, entity.id);
  const [state, formAction, pending] = useActionState(action, initialState);

  useEffect(() => {
    if (state.success) toast.success("Tersimpan");
  }, [state.success]);

  return (
    <form action={formAction} className="flex flex-col gap-5">
      {state.message && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {state.message}
        </p>
      )}

      <div>
        <Label htmlFor="name">Nama entitas</Label>
        <Input
          id="name"
          name="name"
          defaultValue={entity.name}
          required
          className="mt-2"
          aria-invalid={Boolean(state.errors.name)}
        />
        <FieldError messages={state.errors.name} />
      </div>

      <div>
        <Label htmlFor="category">Kategori</Label>
        <Select
          name="category"
          defaultValue={entity.category?.slug}
          items={categories.map((category) => ({ value: category.slug, label: category.name }))}
        >
          <SelectTrigger id="category" className="mt-2 w-full" aria-invalid={Boolean(state.errors.category)}>
            <SelectValue placeholder="Pilih kategori" />
          </SelectTrigger>
          <SelectContent>
            {categories.map((category) => (
              <SelectItem key={category.slug} value={category.slug}>
                {category.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <FieldError messages={state.errors.category} />
      </div>

      <div>
        <Label htmlFor="short_description">Deskripsi singkat</Label>
        <Textarea
          id="short_description"
          name="short_description"
          maxLength={500}
          defaultValue={entity.short_description ?? ""}
          className="mt-2"
        />
        <FieldError messages={state.errors.short_description} />
      </div>

      <Button type="submit" size="lg" disabled={pending} className="self-start">
        {pending ? "Menyimpan..." : "Simpan"}
      </Button>
    </form>
  );
}
