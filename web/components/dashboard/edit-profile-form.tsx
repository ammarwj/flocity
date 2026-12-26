"use client";

import Link from "next/link";
import { useActionState, useEffect, useState } from "react";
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

  const [category, setCategory] = useState(entity.category?.slug ?? "");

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
        <Label htmlFor="category">Kategori utama</Label>
        <Select
          name="category"
          value={category}
          onValueChange={(value) => setCategory(value ?? "")}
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

      <ExtraCategories entity={entity} categories={categories} primary={category} errors={state.errors} />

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

/**
 * Kategori lain tempat entitas ikut muncul di direktori. Jatah dan mana yang
 * tampil datang dari API; pilihan yang tersimpan di luar jatah (paket turun)
 * tetap terkirim ulang, jadi menyimpan nama tidak menghapusnya.
 */
function ExtraCategories({
  entity,
  categories,
  primary,
  errors,
}: {
  entity: EntityDashboard;
  categories: Category[];
  primary: string;
  errors: Record<string, string[]>;
}) {
  const saved = entity.extra_categories ?? [];
  const limit = entity.extra_categories_limit ?? 0;
  const [selected, setSelected] = useState(saved.map((item) => item.slug));

  // API lama belum mengirim field ini: jangan menampilkan pilihan yang tidak tersimpan.
  if (!entity.extra_categories) return null;

  const plansLink = (
    <Link
      href={`/dashboard/entitas/${entity.id}/langganan`}
      className="inline-flex min-h-11 items-center font-semibold text-fc-primary hover:underline"
    >
      Lihat paket
    </Link>
  );

  if (limit === 0 && saved.length === 0) {
    return (
      <div className="flex flex-wrap items-center justify-between gap-x-4 rounded-float bg-fc-bg-hero px-4 py-1 text-fc-body-sm text-fc-ink-soft">
        <p className="py-2">Paket Anda saat ini hanya mencakup satu kategori.</p>
        {plansLink}
      </div>
    );
  }

  const options = categories.filter((item) => item.slug !== primary);
  const value = selected.filter((slug) => slug !== primary);
  const hidden = saved.filter((item) => !item.is_public && value.includes(item.slug));
  const messages = Object.entries(errors)
    .filter(([key]) => key.startsWith("extra_categories"))
    .flatMap(([, text]) => text);

  return (
    <div>
      <div className="flex items-baseline justify-between gap-4">
        <Label htmlFor="extra_categories">Kategori lain</Label>
        <span className="text-fc-body-sm tabular-nums text-fc-muted">
          {value.length} dari {limit}
        </span>
      </div>
      <input type="hidden" name="has_extra_categories" value="1" />
      <Select
        multiple
        name="extra_categories"
        value={value}
        onValueChange={setSelected}
        items={options.map((item) => ({ value: item.slug, label: item.name }))}
      >
        <SelectTrigger id="extra_categories" className="mt-2 w-full min-w-0" aria-invalid={messages.length > 0}>
          <SelectValue placeholder="Pilih kategori lain" />
        </SelectTrigger>
        <SelectContent>
          {options.map((item) => (
            <SelectItem
              key={item.slug}
              value={item.slug}
              disabled={value.length >= limit && !value.includes(item.slug)}
            >
              {item.name}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
      <FieldError messages={messages} />
      {hidden.length > 0 ? (
        <p className="mt-1 flex flex-wrap items-center gap-x-3 text-fc-body-sm text-fc-ink-soft">
          Tidak tampil di paket ini: {hidden.map((item) => item.name).join(", ")}.
          {plansLink}
        </p>
      ) : (
        <p className="mt-2 text-fc-body-sm text-fc-muted">
          Profil Anda juga muncul saat warga membuka kategori ini.
        </p>
      )}
    </div>
  );
}
