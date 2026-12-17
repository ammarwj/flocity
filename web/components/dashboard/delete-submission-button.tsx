"use client";

import { useState } from "react";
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

/**
 * Hapus satu kiriman. Daun client kecil; hanya dirender halaman detail
 * bila `can_delete` dari API `true` (hak owner). Konfirmasinya
 * menyatakan penghapusan permanen — data warga yang dihapus tidak bisa
 * dipulihkan siapa pun, termasuk Flo City.
 */
export function DeleteSubmissionButton({
  submissionUlid,
  backHref,
}: {
  submissionUlid: string;
  backHref: string;
}) {
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function handleDelete() {
    setPending(true);
    setError(null);

    const res = await fetch(`/api/submissions/${submissionUlid}`, { method: "DELETE" });
    const payload = (await res.json()) as { ok: boolean; message?: string };
    setPending(false);

    if (!payload.ok) {
      setError(payload.message ?? "Gagal menghapus kiriman.");
      return;
    }

    toast.success("Kiriman dihapus");
    router.push(backHref);
    router.refresh();
  }

  return (
    <>
      <Button
        type="button"
        variant="outline"
        onClick={() => {
          setError(null);
          setOpen(true);
        }}
      >
        <Trash2Icon />
        Hapus kiriman
      </Button>

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent className="sm:max-w-sm">
          <DialogHeader>
            <DialogTitle>Hapus kiriman ini?</DialogTitle>
            <DialogDescription>
              Satu kiriman akan dihapus permanen beserta isinya. Ini tidak bisa dibatalkan, dan
              data warga yang dihapus tidak bisa dipulihkan siapa pun.
            </DialogDescription>
          </DialogHeader>
          {error && (
            <p role="alert" className="text-fc-body-sm text-fc-danger-cta">
              {error}
            </p>
          )}
          <DialogFooter>
            <Button type="button" variant="danger" disabled={pending} onClick={handleDelete}>
              {pending ? "Menghapus..." : "Hapus kiriman"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
