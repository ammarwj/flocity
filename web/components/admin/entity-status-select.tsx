"use client";

import { useState } from "react";
import { toast } from "sonner";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { updateEntityStatusAction } from "@/app/admin/entitas/actions";

const STATUS_LABEL: Record<string, string> = {
  draft: "Draf",
  published: "Terpublikasi",
  unpublished: "Ditarik",
  suspended: "Ditangguhkan",
};

/**
 * Status entitas — moderasi platform (CLAUDE.md: `updateStatus` TIDAK
 * PERNAH menyentuh `entity_verifications`, jadi mengubah status di sini
 * tidak mengubah verifikasi entitas, dan tidak ada UI yang menyiratkan
 * sebaliknya).
 */
export function EntityStatusSelect({ ulid, status }: { ulid: string; status: string }) {
  const [pending, setPending] = useState(false);

  async function handleChange(value: string | null) {
    if (!value || value === status) return;
    setPending(true);
    const result = await updateEntityStatusAction(
      ulid,
      value as "draft" | "published" | "unpublished" | "suspended"
    );
    setPending(false);

    if (!result.success) {
      toast.error(result.message ?? "Gagal mengubah status entitas.");
      return;
    }
    toast.success("Status entitas diubah");
  }

  return (
    <Select value={status} onValueChange={handleChange} disabled={pending}>
      <SelectTrigger size="sm" className="min-h-11 w-40" aria-label="Ubah status entitas">
        <SelectValue>{STATUS_LABEL[status] ?? status}</SelectValue>
      </SelectTrigger>
      <SelectContent>
        <SelectItem value="draft">Draf</SelectItem>
        <SelectItem value="published">Terpublikasi</SelectItem>
        <SelectItem value="unpublished">Ditarik</SelectItem>
        <SelectItem value="suspended">Ditangguhkan</SelectItem>
      </SelectContent>
    </Select>
  );
}
