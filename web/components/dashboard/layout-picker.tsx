"use client";

import { useId, useState } from "react";
import { toast } from "sonner";
import { segmentClass } from "@/components/shell/filter-bar";
import type { ProfileLayout } from "@/lib/api/types";

/**
 * Pilihan bentuk satu bagian di profil publik. Tersimpan saat diklik, jadi
 * tidak ada tombol "Simpan" yang bisa terlupa; gagal menyimpan
 * mengembalikan pilihan sebelumnya.
 */
export function LayoutPicker({
  ulid,
  section,
  gridLabel,
  value,
  onChange,
  hint,
}: {
  ulid: string;
  section: "catalog" | "articles";
  /** Nama bentuk `grid` untuk bagian ini, mis. "Foto" atau "Kartu". */
  gridLabel: string;
  value: ProfileLayout;
  onChange: (layout: ProfileLayout) => void;
  hint?: string;
}) {
  const labelId = useId();
  const [pending, setPending] = useState(false);
  const options: { value: ProfileLayout; label: string }[] = [
    { value: "list", label: "Daftar" },
    { value: "grid", label: gridLabel },
  ];

  async function choose(next: ProfileLayout, label: string) {
    if (next === value || pending) return;
    const previous = value;
    onChange(next);
    setPending(true);

    let message: string | null = null;
    try {
      const res = await fetch(`/api/entities/${ulid}/${section}/layout`, {
        method: "PUT",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ layout: next }),
      });
      const payload = (await res.json()) as { ok: boolean; message?: string };
      if (!payload.ok) message = payload.message ?? "Gagal menyimpan tampilan.";
    } catch {
      message = "Gagal menyimpan tampilan. Periksa koneksi, lalu coba lagi.";
    }
    setPending(false);

    if (message) {
      onChange(previous);
      toast.error(message);
      return;
    }
    toast.success(`Tampilan di profil: ${label}`);
  }

  return (
    <div>
      <div className="flex flex-col gap-x-4 gap-y-2 sm:flex-row sm:items-center">
        <span id={labelId} className="text-fc-body-sm font-medium text-fc-ink">
          Tampilan di profil
        </span>
        <div
          role="group"
          aria-labelledby={labelId}
          aria-busy={pending}
          className="grid w-full grid-cols-2 rounded-pill border border-fc-line bg-fc-surface p-[3px] sm:flex sm:w-auto"
        >
          {options.map((option) => (
            <button
              key={option.value}
              type="button"
              aria-pressed={option.value === value}
              onClick={() => choose(option.value, option.label)}
              className={segmentClass(option.value === value)}
            >
              {option.label}
            </button>
          ))}
        </div>
      </div>
      {hint && <p className="mt-2 max-w-[70ch] text-fc-body-sm text-fc-muted">{hint}</p>}
    </div>
  );
}
