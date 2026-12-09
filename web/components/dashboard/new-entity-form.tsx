"use client";

import { useActionState, useState } from "react";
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
import type { Category } from "@/lib/api/types";
import { createEntityAction, type CreateEntityState } from "@/app/dashboard/entitas/baru/actions";

const initialState: CreateEntityState = { errors: {}, message: null };

/**
 * Form buat entitas — Server Action (`useActionState`), bukan fetch
 * manual. `category` diterima dari server component pemanggil (sudah
 * dari `getCategories()`, bukan hardcode — CLAUDE.md "daftar kategori
 * tidak hardcode"). Checkbox persetujuan adalah gerbang PROAKTIF di
 * klien yang mencerminkan `agree_terms: accepted` wajib di server
 * (`StoreEntityRequest`) — tombol submit tetap disabled sampai dicentang,
 * dan server tetap jadi penjawab akhir lewat `formData.get("agree_terms")`.
 */
export function NewEntityForm({ categories }: { categories: Category[] }) {
  const [state, formAction, pending] = useActionState(createEntityAction, initialState);
  const [agreed, setAgreed] = useState(false);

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
          required
          className="mt-2"
          aria-invalid={Boolean(state.errors.name)}
        />
        <FieldError messages={state.errors.name} />
      </div>

      <div>
        <Label htmlFor="category">Kategori</Label>
        <Select name="category" required>
          <SelectTrigger
            id="category"
            className="mt-2 w-full"
            aria-invalid={Boolean(state.errors.category)}
          >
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
          className="mt-2"
          placeholder="Satu-dua kalimat tentang entitas Anda."
        />
        <FieldError messages={state.errors.short_description} />
      </div>

      <label className="flex min-h-11 items-start gap-3 text-fc-body text-fc-ink-soft">
        <input
          type="checkbox"
          name="agree_terms"
          checked={agreed}
          onChange={(event) => setAgreed(event.target.checked)}
          required
          className="mt-1 size-5 shrink-0 accent-fc-primary"
        />
        Saya menyetujui ketentuan penggunaan dan menyatakan berhak mengelola entitas ini.
      </label>
      <FieldError messages={state.errors.agree_terms} />

      <Button type="submit" size="lg" disabled={pending || !agreed} className="w-full">
        {pending ? "Membuat..." : "Buat Entitas"}
      </Button>
    </form>
  );
}
