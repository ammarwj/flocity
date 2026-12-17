"use client";

import { useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { toast } from "sonner";
import { Trash2Icon } from "lucide-react";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";

type Row = { id: string; submittedLabel: string };

/**
 * Daftar kiriman formulir (Phase 4 Tahap 5). Hanya MEMBAWA waktu kirim —
 * isi kiriman adalah data pribadi warga dan API sengaja tidak
 * mengirimkannya di daftar; komponen ini tidak mengambil detail satu per
 * satu untuk "melengkapi" baris.
 *
 * `canDelete` = `can_delete_form_submissions` (hak kepemilikan owner,
 * bukan izin). Untuk operator walau semua izin formulir diberikan nilainya
 * `false`, dan kotak pilih serta tombol hapus TIDAK dirender sama sekali
 * (bukan dikelabukan). 403 dari server tetap ditangani.
 *
 * Penghapusan permanen: dialog menyebut berapa kiriman yang akan hilang
 * dan bahwa itu tidak bisa dibatalkan. Hapus massal gagal utuh di server
 * (tidak ada penghapusan sebagian) — pesannya diteruskan apa adanya.
 */
export function SubmissionsManager({
  entityUlid,
  formUlid,
  rows,
  canDelete,
}: {
  entityUlid: string;
  formUlid: string;
  rows: Row[];
  canDelete: boolean;
}) {
  const router = useRouter();
  const [selected, setSelected] = useState<Set<string>>(new Set());
  const [dialogOpen, setDialogOpen] = useState(false);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const allSelected = rows.length > 0 && rows.every((row) => selected.has(row.id));

  function toggle(id: string) {
    setSelected((prev) => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  }

  function toggleAll() {
    setSelected(allSelected ? new Set() : new Set(rows.map((row) => row.id)));
  }

  async function handleDelete() {
    setPending(true);
    setError(null);

    const res = await fetch(`/api/entities/${entityUlid}/forms/${formUlid}/submissions`, {
      method: "DELETE",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ submissions: Array.from(selected) }),
    });
    const payload = (await res.json()) as {
      ok: boolean;
      message?: string;
      errors?: Record<string, string[]>;
    };
    setPending(false);

    if (!payload.ok) {
      setError(
        payload.errors?.submissions?.[0] ?? payload.message ?? "Gagal menghapus kiriman."
      );
      return;
    }

    const count = selected.size;
    setSelected(new Set());
    setDialogOpen(false);
    toast.success(`${count} kiriman dihapus`);
    router.refresh();
  }

  return (
    <div className="flex flex-col gap-4">
      {canDelete && (
        <div className="flex flex-wrap items-center justify-between gap-3">
          <label className="inline-flex min-h-11 cursor-pointer items-center gap-3 text-fc-body text-fc-ink-soft">
            <input
              type="checkbox"
              checked={allSelected}
              onChange={toggleAll}
              className="size-5 accent-fc-primary"
            />
            Pilih semua di halaman ini
          </label>
          {selected.size > 0 && (
            <Button
              type="button"
              variant="danger"
              onClick={() => {
                setError(null);
                setDialogOpen(true);
              }}
            >
              <Trash2Icon />
              Hapus {selected.size} kiriman
            </Button>
          )}
        </div>
      )}

      <ul className="flex flex-col divide-y divide-fc-line rounded-float border border-fc-line">
        {rows.map((row) => (
          <li key={row.id} className="flex items-center gap-3 px-4">
            {canDelete && (
              <label className="flex min-h-11 min-w-11 cursor-pointer items-center justify-center">
                <input
                  type="checkbox"
                  checked={selected.has(row.id)}
                  onChange={() => toggle(row.id)}
                  aria-label={`Pilih kiriman ${row.submittedLabel}`}
                  className="size-5 accent-fc-primary"
                />
              </label>
            )}
            <Link
              href={`/dashboard/entitas/${entityUlid}/formulir/${formUlid}/kiriman/${row.id}`}
              className="flex min-h-14 flex-1 items-center justify-between gap-3 text-fc-body text-fc-ink hover:text-fc-primary"
            >
              <span className="tabular-nums">{row.submittedLabel}</span>
              <span className="text-fc-body-sm font-medium text-fc-primary">Buka</span>
            </Link>
          </li>
        ))}
      </ul>

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent className="sm:max-w-sm">
          <DialogHeader>
            <DialogTitle>
              Hapus {selected.size} kiriman?
            </DialogTitle>
            <DialogDescription>
              {selected.size} kiriman akan dihapus permanen beserta isinya. Ini tidak bisa
              dibatalkan, dan data warga yang dihapus tidak bisa dipulihkan siapa pun.
            </DialogDescription>
          </DialogHeader>
          {error && (
            <p role="alert" className="text-fc-body-sm text-fc-danger-cta">
              {error}
            </p>
          )}
          <DialogFooter>
            <Button type="button" variant="danger" disabled={pending} onClick={handleDelete}>
              {pending ? "Menghapus..." : `Hapus ${selected.size} kiriman`}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
