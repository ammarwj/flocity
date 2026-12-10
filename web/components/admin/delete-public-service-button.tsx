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
import { deletePublicServiceAction } from "@/app/admin/layanan/actions";

/**
 * Hapus layanan = SOFT DELETE di server (`PublicService::delete()`,
 * `Admin\PublicServiceController::destroy()`) — baris tetap ada di
 * database, hilang dari publik (CLAUDE.md §9.2). Dialog konfirmasi
 * dipakai karena aksi ini, walau reversibel di database, tidak
 * reversibel dari dashboard (tidak ada endpoint restore) — beda dari
 * `unpublish` yang punya tombol baliknya sendiri.
 */
export function DeletePublicServiceButton({ ulid, name }: { ulid: string; name: string }) {
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);

  async function handleConfirm() {
    setPending(true);
    const result = await deletePublicServiceAction(ulid);
    setPending(false);

    if (result.message) {
      toast.error(result.message);
      setOpen(false);
    }
    // Sukses: `deletePublicServiceAction` redirect ke `/admin/layanan`,
    // jadi tidak ada state sukses untuk ditangani di sini.
  }

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger render={<Button type="button" variant="outline" className="min-h-11" />}>
        <TrashIcon />
        Hapus
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Hapus {name}?</DialogTitle>
          <DialogDescription>
            Layanan ini hilang dari halaman publik. Baris tetap tersimpan di database, tapi
            dashboard ini tidak punya tombol untuk memulihkannya.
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
