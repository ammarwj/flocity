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
import { updateUserPlatformRoleAction } from "@/app/admin/pengguna/actions";
import type { PlatformRoleSlug } from "@/lib/api/admin-types";

const ROLE_LABEL: Record<string, string> = {
  super_admin: "Super Admin",
  admin: "Admin",
};

/**
 * Role platform — hanya dua (CLAUDE.md "role platform... dua sumbu
 * terpisah, dua role per sumbu"). Memberi/mencabut role ini adalah
 * privilese Super Admin murni (`UserPolicy::managePlatformRole`), jadi
 * komponen ini hanya DIRENDER oleh pemanggil kalau viewer super admin —
 * gate proaktifnya di `UserTable`, bukan di sini, supaya satu tempat
 * yang menjawab "siapa boleh melihat kontrol ini".
 */
export function UserRoleSelect({
  ulid,
  platformRole,
  isSelf,
}: {
  ulid: string;
  platformRole: PlatformRoleSlug | null;
  isSelf: boolean;
}) {
  const [pending, setPending] = useState(false);
  const value = platformRole ?? "none";

  async function handleChange(next: string | null) {
    if (!next || next === value) return;
    setPending(true);
    const result = await updateUserPlatformRoleAction(
      ulid,
      next === "none" ? null : (next as PlatformRoleSlug)
    );
    setPending(false);

    if (!result.success) {
      toast.error(result.message ?? "Gagal mengubah role platform.");
      return;
    }
    toast.success("Role platform diubah");
  }

  return (
    <Select value={value} onValueChange={handleChange} disabled={pending || isSelf}>
      <SelectTrigger size="sm" className="min-h-11 w-40" aria-label="Ubah role platform">
        <SelectValue>{platformRole ? ROLE_LABEL[platformRole] : "Bukan staf"}</SelectValue>
      </SelectTrigger>
      <SelectContent>
        <SelectItem value="none">Bukan staf</SelectItem>
        <SelectItem value="admin">Admin</SelectItem>
        <SelectItem value="super_admin">Super Admin</SelectItem>
      </SelectContent>
    </Select>
  );
}
