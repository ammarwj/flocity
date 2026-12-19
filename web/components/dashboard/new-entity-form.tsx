"use client";

import { useActionState, useState } from "react";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Button } from "@/components/ui/button";
import { FieldError } from "@/components/ui/field-error";
import { EntityCard } from "@/components/directory/entity-card";
import { cn } from "@/lib/cn";
import { tintOrDefault } from "@/lib/tint-contrast";
import type { Category } from "@/lib/api/types";
import { createEntityAction, type CreateEntityState } from "@/app/dashboard/entitas/baru/actions";

const initialState: CreateEntityState = { errors: {}, message: null };
const DESCRIPTION_MAX = 500;

/**
 * Form buat entitas — Server Action (`useActionState`), bukan fetch
 * manual. Kategori dari server component pemanggil (`getCategories()`,
 * bukan hardcode — CLAUDE.md "daftar kategori tidak hardcode").
 *
 * Kategori dipilih lewat ubin bertint, bukan dropdown: sepuluh pilihan
 * yang terlihat sekaligus lebih cepat dipindai pemilik warung daripada
 * daftar yang harus dibuka, dan tint-nya sama dengan yang muncul di
 * direktori. Radio asli di dalam label `relative` (lihat `Choice` di
 * `catalog-manager.tsx` untuk alasan `relative`).
 *
 * Pratinjau di kanan adalah `EntityCard` direktori yang sesungguhnya,
 * diisi dari isian form — pemilik melihat kartu yang akan dilihat warga.
 *
 * Persetujuan: checkbox `required` (browser menahan kirim dan menyebut
 * alasannya) + `agree_terms: accepted` di server sebagai penjawab akhir.
 * Tombol TIDAK dikelabukan: tombol mati tanpa penjelasan membuat orang
 * mengira formnya rusak.
 */
export function NewEntityForm({ categories }: { categories: Category[] }) {
  const [state, formAction, pending] = useActionState(createEntityAction, initialState);
  const [name, setName] = useState("");
  const [categorySlug, setCategorySlug] = useState<string | null>(null);
  const [description, setDescription] = useState("");

  const category = categories.find((c) => c.slug === categorySlug) ?? null;

  return (
    <div className="grid grid-cols-[minmax(0,1fr)_340px] items-start gap-8 max-[900px]:grid-cols-1">
      <form
        action={formAction}
        className="flex flex-col gap-7 rounded-card bg-fc-surface p-8 shadow-fc-card max-[900px]:p-5"
      >
        {state.message && (
          <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
            {state.message}
          </p>
        )}

        <div>
          <Label htmlFor="name">Nama</Label>
          <p id="name-hint" className="mt-1 text-fc-body-sm text-fc-muted">
            Tulis seperti yang dikenal warga, misalnya di papan nama.
          </p>
          <Input
            id="name"
            name="name"
            required
            maxLength={255}
            value={name}
            onChange={(e) => setName(e.target.value)}
            placeholder="Contoh: Warung Makan Ibu Sinta"
            aria-describedby="name-hint"
            aria-invalid={Boolean(state.errors.name)}
            className="mt-3"
          />
          <FieldError messages={state.errors.name} />
        </div>

        <fieldset aria-describedby={state.errors.category ? "category-error" : undefined}>
          <legend className="text-sm font-medium text-fc-ink">Kategori</legend>
          <p className="mt-1 text-fc-body-sm text-fc-muted">
            Menentukan di mana warga menemukan Anda di direktori.
          </p>
          <div className="mt-3 grid grid-cols-2 gap-2">
            {categories.map((c) => {
              const checked = c.slug === categorySlug;
              return (
                <label
                  key={c.slug}
                  className={cn(
                    "relative flex min-h-12 cursor-pointer items-center gap-3 rounded-icon border px-3.5 py-2 text-fc-body font-medium leading-snug max-[520px]:gap-2.5 max-[520px]:px-3 max-[520px]:text-fc-body-sm transition-colors",
                    "has-[:focus-visible]:outline-3 has-[:focus-visible]:outline-offset-3 has-[:focus-visible]:outline-fc-primary",
                    checked
                      ? "border-fc-primary bg-fc-surface text-fc-primary-ink ring-1 ring-fc-primary ring-inset"
                      : "border-fc-line bg-fc-surface text-fc-ink-soft hover:border-fc-step"
                  )}
                >
                  <input
                    type="radio"
                    name="category"
                    value={c.slug}
                    checked={checked}
                    onChange={() => setCategorySlug(c.slug)}
                    required
                    className="sr-only"
                  />
                  <span
                    aria-hidden
                    className="size-5 shrink-0 rounded-[6px] ring-1 ring-fc-line ring-inset"
                    style={{ backgroundColor: tintOrDefault(c.tint) }}
                  />
                  {c.name}
                </label>
              );
            })}
          </div>
          <div id="category-error">
            <FieldError messages={state.errors.category} />
          </div>
        </fieldset>

        <div>
          <div className="flex items-baseline justify-between gap-3">
            <Label htmlFor="short_description">
              Deskripsi singkat <span className="font-normal text-fc-muted">(boleh dikosongkan)</span>
            </Label>
            <span className="text-fc-body-sm text-fc-muted tabular-nums" aria-live="polite">
              {description.length}/{DESCRIPTION_MAX}
            </span>
          </div>
          <Textarea
            id="short_description"
            name="short_description"
            maxLength={DESCRIPTION_MAX}
            value={description}
            onChange={(e) => setDescription(e.target.value)}
            className="mt-3"
            placeholder="Apa yang Anda tawarkan dan untuk siapa. Satu-dua kalimat cukup."
          />
          <FieldError messages={state.errors.short_description} />
        </div>

        <div className="border-t border-fc-line pt-6">
          <label className="flex min-h-11 cursor-pointer items-start gap-3 text-fc-body text-fc-ink-soft">
            <input
              type="checkbox"
              name="agree_terms"
              required
              className="mt-0.5 size-5 shrink-0 cursor-pointer accent-fc-primary"
            />
            Saya menyetujui ketentuan penggunaan dan berhak mengelola entitas ini.
          </label>
          <FieldError messages={state.errors.agree_terms} />

          <Button type="submit" size="lg" disabled={pending} className="mt-5 w-full">
            {pending ? "Membuat entitas..." : "Buat entitas"}
          </Button>
        </div>
      </form>

      <aside aria-label="Pratinjau dan langkah berikutnya" className="flex flex-col gap-6 min-[901px]:sticky min-[901px]:top-6">
        <div>
          <p className="text-fc-body-sm font-semibold text-fc-ink-soft">Kartu Anda di direktori</p>
          <div inert className="mt-3">
            <EntityCard
              entity={{
                id: "preview",
                slug: "preview",
                name: name.trim() || "Nama entitas Anda",
                category: category ?? { slug: "lainnya", name: "Pilih kategori", tint: null },
                short_description: description.trim() || null,
                is_published: false,
                verification_status: "unverified",
                published_at: "",
              }}
            />
          </div>
        </div>

        <div>
          <p className="text-fc-body-sm font-semibold text-fc-ink-soft">Sesudah dibuat</p>
          <ol className="mt-3 flex flex-col gap-3 text-fc-body-sm text-fc-muted">
            <li className="flex gap-3">
              <span className="w-4 shrink-0 font-semibold text-fc-ink">1</span>
              Entitas tersimpan sebagai draf. Belum ada yang bisa melihatnya.
            </li>
            <li className="flex gap-3">
              <span className="w-4 shrink-0 font-semibold text-fc-ink">2</span>
              Lengkapi lokasi, kontak, dan logo supaya warga mudah menghubungi.
            </li>
            <li className="flex gap-3">
              <span className="w-4 shrink-0 font-semibold text-fc-ink">3</span>
              Publikasikan. Profil dasar tetap gratis, selamanya.
            </li>
          </ol>
        </div>
      </aside>
    </div>
  );
}
