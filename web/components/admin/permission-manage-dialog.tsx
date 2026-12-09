"use client";

import { useState } from "react";
import { toast } from "sonner";
import { SlidersHorizontalIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import {
  setUserPermissionAction,
  clearUserPermissionAction,
} from "@/app/admin/pengguna/actions";
import { PLATFORM_PERMISSIONS } from "@/lib/api/admin-types";

/**
 * Kelola izin platform per-anggota (keputusan user 2026-12-08). Dialog
 * ini SENGAJA tidak menampilkan status "saat ini" per permission — API
 * (`AdminUserResource`) tidak menerbitkan daftar override user, hanya
 * `platform_role`. Mencari tahu status sekarang butuh endpoint baru di
 * luar scope tugas ini (dicatat di laporan sebagai gap). Setiap aksi di
 * sini langsung menulis lewat `PermissionOverrideService`
 * (grant/deny/clear) dan server yang memutuskan berhasil atau tidak —
 * gate reaktif (toast error) menangani penolakan 403/422 yang sebenarnya
 * (contoh: target bukan staf, atau target Super Admin — keduanya ditolak
 * `PermissionOverrideService`, bukan ditebak di sini).
 */
export function PermissionManageDialog({ ulid, userName }: { ulid: string; userName: string }) {
  const [pendingSlug, setPendingSlug] = useState<string | null>(null);

  async function handleSet(permission: string, effect: "grant" | "deny") {
    setPendingSlug(permission);
    const result = await setUserPermissionAction(ulid, permission, effect);
    setPendingSlug(null);

    if (!result.success) {
      toast.error(result.message ?? "Gagal mengatur izin.");
      return;
    }
    toast.success("Izin diperbarui");
  }

  async function handleClear(permission: string) {
    setPendingSlug(permission);
    const result = await clearUserPermissionAction(ulid, permission);
    setPendingSlug(null);

    if (!result.success) {
      toast.error(result.message ?? "Gagal mencabut izin.");
      return;
    }
    toast.success("Izin dikembalikan ke default role");
  }

  return (
    <Dialog>
      <DialogTrigger
        render={
          <Button variant="outline" size="sm" className="min-h-11" aria-label={`Kelola izin ${userName}`} />
        }
      >
        <SlidersHorizontalIcon />
        Izin
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Izin platform — {userName}</DialogTitle>
          <DialogDescription>
            Lantai role `admin` sempit secara sengaja. Beri atau larang wewenang satu
            per satu; mencabut kembalikan ke default role.
          </DialogDescription>
        </DialogHeader>

        <div className="flex max-h-96 flex-col gap-3 overflow-y-auto pr-1">
          {PLATFORM_PERMISSIONS.map((permission) => (
            <div
              key={permission.slug}
              className="flex flex-wrap items-center justify-between gap-2 rounded-float border border-fc-line p-3"
            >
              <span className="text-fc-body-sm text-fc-ink">{permission.label}</span>
              <div className="flex gap-1.5">
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  disabled={pendingSlug === permission.slug}
                  onClick={() => handleSet(permission.slug, "grant")}
                >
                  Izinkan
                </Button>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  disabled={pendingSlug === permission.slug}
                  onClick={() => handleSet(permission.slug, "deny")}
                >
                  Larang
                </Button>
                <Button
                  type="button"
                  variant="ghost"
                  size="sm"
                  disabled={pendingSlug === permission.slug}
                  onClick={() => handleClear(permission.slug)}
                >
                  Cabut
                </Button>
              </div>
            </div>
          ))}
        </div>
      </DialogContent>
    </Dialog>
  );
}
