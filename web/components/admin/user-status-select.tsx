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
import { updateUserStatusAction } from "@/app/admin/pengguna/actions";

const STATUS_LABEL: Record<string, string> = {
  active: "Aktif",
  suspended: "Nonaktif sementara",
  banned: "Diblokir",
};

/**
 * Status akun pengguna — gate proaktif: akun sendiri tidak bisa diubah
 * jadi nonaktif/diblokir lewat kontrol ini (`disableSelfLockout`), cermin
 * `UserController::updateStatus` yang menolak 422 pada kasus itu. Gate
 * reaktif: pesan 422 lain dari server (mis. target bukan staf, atau
 * kebijakan lain) tetap ditampilkan lewat toast, bukan ditelan diam-diam.
 */
export function UserStatusSelect({
  ulid,
  status,
  isSelf,
}: {
  ulid: string;
  status: string;
  isSelf: boolean;
}) {
  const [pending, setPending] = useState(false);

  async function handleChange(value: string | null) {
    if (!value || value === status) return;
    setPending(true);
    const result = await updateUserStatusAction(
      ulid,
      value as "active" | "suspended" | "banned"
    );
    setPending(false);

    if (!result.success) {
      toast.error(result.message ?? "Gagal mengubah status.");
      return;
    }
    toast.success("Status diubah");
  }

  return (
    <Select value={status} onValueChange={handleChange} disabled={pending}>
      <SelectTrigger size="sm" className="min-h-11 w-40" aria-label="Ubah status akun">
        <SelectValue>{STATUS_LABEL[status] ?? status}</SelectValue>
      </SelectTrigger>
      <SelectContent>
        <SelectItem value="active">Aktif</SelectItem>
        {/*
          Menjadikan diri sendiri nonaktif/diblokir ditolak server
          (UserController@updateStatus) — opsi itu disembunyikan untuk
          baris sendiri, bukan ditampilkan lalu ditolak (skill
          design-system §"kontrol yang hanya bisa menjawab 422
          disembunyikan").
        */}
        {!isSelf && <SelectItem value="suspended">Nonaktif sementara</SelectItem>}
        {!isSelf && <SelectItem value="banned">Diblokir</SelectItem>}
      </SelectContent>
    </Select>
  );
}
