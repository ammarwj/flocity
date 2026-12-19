"use client";

import { useActionState, useEffect, useState } from "react";
import { toast } from "sonner";
import { PencilIcon, PlusIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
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
import { createFaqAction, updateFaqAction } from "@/app/admin/faq/actions";
import { initialFaqFormState } from "@/app/admin/faq/form-state";
import type { AdminFaq } from "@/lib/api/admin-types";

/**
 * Form FAQ di satu dialog — dipakai untuk BUAT dan UBAH (pola
 * `CategoryFormDialog`).
 *
 * `maxLength` di input hanya kenyamanan: batas sebenarnya (255 / 2000)
 * ditegakkan `StoreFaqRequest`/`UpdateFaqRequest`, dan pesan 422-nya
 * tampil inline di bawah field lewat `FieldError`, bukan toast.
 *
 * Kotak "Tampilkan di beranda" default MENYALA untuk FAQ baru — sama
 * dengan default kolom `is_published` di database — supaya form dan
 * server tidak punya dua jawaban berbeda untuk "kalau tidak diisi".
 */
export function FaqFormDialog({ mode, faq }: { mode: "create" | "edit"; faq?: AdminFaq }) {
  const [open, setOpen] = useState(false);
  const action = mode === "create" ? createFaqAction : updateFaqAction.bind(null, faq!.ulid);
  const [state, formAction, pending] = useActionState(action, initialFaqFormState);

  useEffect(() => {
    if (!state.success) return;
    toast.success(mode === "create" ? "Pertanyaan ditambahkan" : "Tersimpan");
    queueMicrotask(() => setOpen(false));
  }, [state, mode]);

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger
        render={
          mode === "create" ? (
            <Button variant="accent" />
          ) : (
            <Button
              variant="outline"
              size="sm"
              className="min-h-11"
              aria-label={`Ubah pertanyaan: ${faq?.question}`}
            />
          )
        }
      >
        {mode === "create" ? (
          <>
            <PlusIcon />
            Tambah pertanyaan
          </>
        ) : (
          <PencilIcon />
        )}
      </DialogTrigger>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{mode === "create" ? "Tambah pertanyaan" : "Ubah pertanyaan"}</DialogTitle>
          <DialogDescription>
            Jawaban di sini dibaca setiap pengunjung beranda sebagai jawaban resmi Flo City.
          </DialogDescription>
        </DialogHeader>

        <form action={formAction} className="flex flex-col gap-4">
          {state.message && (
            <p
              role="alert"
              className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta"
            >
              {state.message}
            </p>
          )}

          <div>
            <Label htmlFor="faq-question">Pertanyaan</Label>
            <Input
              id="faq-question"
              name="question"
              required
              maxLength={255}
              defaultValue={faq?.question}
              className="mt-2"
              aria-invalid={Boolean(state.errors.question)}
            />
            <FieldError messages={state.errors.question} />
          </div>

          <div>
            <Label htmlFor="faq-answer">Jawaban</Label>
            <Textarea
              id="faq-answer"
              name="answer"
              required
              rows={6}
              maxLength={2000}
              defaultValue={faq?.answer}
              className="mt-2"
              aria-invalid={Boolean(state.errors.answer)}
            />
            <FieldError messages={state.errors.answer} />
          </div>

          <div>
            <Label htmlFor="faq-sort-order">Urutan tampil</Label>
            <Input
              id="faq-sort-order"
              name="sort_order"
              type="number"
              min={0}
              defaultValue={faq?.sort_order ?? 0}
              className="mt-2 max-w-[160px]"
              aria-invalid={Boolean(state.errors.sort_order)}
            />
            <p className="mt-1 text-fc-body-sm text-fc-muted">Angka kecil tampil lebih dulu.</p>
            <FieldError messages={state.errors.sort_order} />
          </div>

          <div className="flex min-h-11 items-center gap-2">
            <input
              id="faq-is-published"
              name="is_published"
              type="checkbox"
              defaultChecked={faq?.is_published ?? true}
              className="size-5 rounded border-fc-line accent-fc-primary"
            />
            <Label htmlFor="faq-is-published">Tampilkan di beranda</Label>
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
