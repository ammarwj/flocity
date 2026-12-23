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
import { deleteFooterLinkAction } from "@/app/admin/tautan-footer/actions";

/**
 * Hapus satu tautan footer, dengan konfirmasi. Dialognya menawarkan jalan
 * yang bisa dibatalkan: matikan "Tampilkan di footer".
 */
export function DeleteFooterLinkButton({ ulid, name }: { ulid: string; name: string }) {
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);

  async function handleConfirm() {
    setPending(true);
    const result = await deleteFooterLinkAction(ulid);
    setPending(false);
    setOpen(false);

    if (result.message) {
      toast.error(result.message);
      return;
    }
    toast.success("Tautan dihapus");
  }

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger
        render={<Button variant="outline" size="sm" className="min-h-11" aria-label={`Hapus ${name}`} />}
      >
        <Trash2Icon />
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Hapus tautan ini?</DialogTitle>
          <DialogDescription>
            {name} akan hilang permanen dari footer. Untuk menyembunyikannya sementara, ubah tautan
            dan matikan &ldquo;Tampilkan di footer&rdquo;.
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
