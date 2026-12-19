"use client";

import { useState } from "react";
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
  DialogTrigger,
} from "@/components/ui/dialog";
import { deleteFaqAction } from "@/app/admin/faq/actions";

/**
 * Hapus satu FAQ, dengan konfirmasi. FAQ tidak direferensikan tabel lain
 * (`Admin\FaqController::destroy`), jadi hapus tidak meninggalkan apa pun
 * yang menggantung — tetapi tetap tidak bisa dibatalkan, dan dialognya
 * menawarkan jalan yang bisa dibatalkan: matikan "Tampilkan di beranda".
 */
export function DeleteFaqButton({ ulid, question }: { ulid: string; question: string }) {
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);

  async function handleConfirm() {
    setPending(true);
    const result = await deleteFaqAction(ulid);
    setPending(false);
    setOpen(false);

    if (result.message) {
      toast.error(result.message);
      return;
    }
    toast.success("Pertanyaan dihapus");
  }

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger
        render={
          <Button
            variant="outline"
            size="sm"
            className="min-h-11"
            aria-label={`Hapus pertanyaan: ${question}`}
          />
        }
      >
        <Trash2Icon />
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Hapus pertanyaan ini?</DialogTitle>
          <DialogDescription>
            &ldquo;{question}&rdquo; akan hilang permanen. Untuk menyembunyikannya sementara, ubah
            pertanyaan dan matikan &ldquo;Tampilkan di beranda&rdquo;.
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
