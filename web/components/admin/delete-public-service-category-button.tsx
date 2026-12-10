"use client";

import { useState } from "react";
import { toast } from "sonner";
import { TrashIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { deletePublicServiceCategoryAction } from "@/app/admin/layanan/kategori/actions";

/**
 * `category_id` di `public_services` punya `restrictOnDelete` — API
 * membalas 422 ber-field `category` kalau kategori masih dipakai
 * (docs/phase3-progress.md Tahap 3). Pesan itu ditampilkan sebagai
 * toast di sini karena ia bukan validasi FORM (tidak ada field untuk
 * melekatkannya), tapi tetap menyebut apa yang salah — bukan error
 * generik.
 */
export function DeletePublicServiceCategoryButton({ slug, name }: { slug: string; name: string }) {
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);

  async function handleConfirm() {
    setPending(true);
    const result = await deletePublicServiceCategoryAction(slug);
    setPending(false);
    setOpen(false);

    if (result.message) {
      toast.error(result.message);
      return;
    }
    toast.success("Kategori dihapus");
  }

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger
        render={
          <Button variant="outline" size="sm" className="min-h-11" aria-label={`Hapus kategori ${name}`} />
        }
      >
        <TrashIcon />
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Hapus {name}?</DialogTitle>
          <DialogDescription>
            Kategori yang masih dipakai layanan publik tidak bisa dihapus — pindahkan layanannya
            ke kategori lain dulu.
          </DialogDescription>
        </DialogHeader>
        <DialogFooter className="-mx-0 -mb-0 rounded-none border-0 bg-transparent p-0">
          <Button type="button" variant="outline" disabled={pending} onClick={() => setOpen(false)}>
            Batal
          </Button>
          <Button type="button" variant="danger" disabled={pending} onClick={handleConfirm}>
            {pending ? "Menghapus..." : "Hapus"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
