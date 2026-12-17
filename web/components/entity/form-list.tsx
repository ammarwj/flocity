import Link from "next/link";
import { Button } from "@/components/ui/button";
import type { PublicFormSummary } from "@/lib/api/types";

/**
 * Formulir di profil publik (Phase 4 Tahap 5). Server component murni.
 * `forms` sudah dipotong batas paket dan hanya berisi yang aktif —
 * kosong berarti "tidak ada formulir untuk ditampilkan", apa pun
 * sebabnya, sehingga section tidak dirender (bukan heading tanpa isi).
 * Hanya identitas formulir yang ada di sini; susunan isian dibaca di
 * halaman formulirnya.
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
    <section
      aria-labelledby="formulir-heading"
      className="mx-auto max-w-[1280px] px-16 pb-10 max-[900px]:px-6"
    >
      <h2
        id="formulir-heading"
        className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]"
      >
        Formulir
      </h2>
      <ul className="mt-6 grid grid-cols-[repeat(auto-fit,minmax(280px,1fr))] gap-4.5">
        {forms.map((form) => (
          <li
            key={form.id}
            className="flex flex-col items-start gap-3 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5"
          >
            <div>
              <h3 className="text-fc-h3-card font-semibold text-fc-ink">{form.name}</h3>
              {form.description && (
                <p className="mt-1 line-clamp-3 text-fc-body-sm text-fc-muted">
                  {form.description}
                </p>
              )}
            </div>
            <Button
              variant="outline"
              render={<Link href={`/${categorySlug}/${entitySlug}/formulir/${form.slug}`} />}
            >
              Isi formulir
            </Button>
          </li>
        ))}
      </ul>
    </section>
  );
}
