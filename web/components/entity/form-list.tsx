import Link from "next/link";
import { FileText } from "lucide-react";
import type { PublicFormSummary } from "@/lib/api/types";

/**
 * Formulir di profil publik (Phase 4 Tahap 5), tampil di panel samping
 * dekat kontak: formulir adalah cara lain menghubungi pengelola, jadi ia
 * duduk bersama WhatsApp dan telepon, bukan sebagai section konten.
 *
 * Server component murni. `forms` sudah dipotong batas paket dan hanya
 * berisi yang aktif; kosong = tidak dirender. Hanya identitas formulir —
 * susunan isian dibaca di halaman formulirnya.
 */
export function FormList({
  forms,
  categorySlug,
  entitySlug,
}: {
  forms: PublicFormSummary[];
  categorySlug: string;
  entitySlug: string;
}) {
  if (forms.length === 0) return null;

  return (
    <section aria-labelledby="formulir-heading" className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
      <h2 id="formulir-heading" className="text-fc-h3-card font-semibold text-fc-ink">
        Formulir
      </h2>
      <ul className="mt-2 flex flex-col">
        {forms.map((form) => (
          <li key={form.id} className="border-b border-fc-line last:border-b-0">
            <Link
              href={`/${categorySlug}/${entitySlug}/formulir/${form.slug}`}
              className="group flex min-h-11 gap-3 py-3"
            >
              <FileText className="mt-0.5 size-4.5 shrink-0 text-fc-muted" aria-hidden />
              <span className="min-w-0">
                <span className="block text-fc-body font-semibold text-fc-primary group-hover:underline">
                  {form.name}
                </span>
                {form.description && (
                  <span className="mt-0.5 line-clamp-2 block text-fc-body-sm text-fc-muted">{form.description}</span>
                )}
              </span>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  );
}
