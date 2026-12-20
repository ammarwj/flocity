"use client";

import { useState } from "react";
import { toast } from "sonner";
import { Trash2Icon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import type { EntityMember } from "@/lib/api/types";
import {
  removeMemberAction,
  setMemberPermissionAction,
  clearMemberPermissionAction,
} from "@/app/dashboard/entitas/[ulid]/anggota/actions";

/** Izin yang bisa diberikan owner ke operator per-anggota (PRD §3.4). */
const ASSIGNABLE_PERMISSIONS = [
  { slug: "entity.profile.manage", label: "Kelola profil" },
  { slug: "entity.gallery.manage", label: "Kelola galeri" },
  { slug: "entity.members.manage", label: "Kelola anggota" },
  { slug: "entity.publish", label: "Publikasikan" },
];

/**
 * Daftar anggota + kelola izin. `canManageMembers` gerbang undang/keluarkan
 * (dari `EntityResource.can_manage_members`); `isCurrentUserOwner`
 * gerbang kelola IZIN — PUT/DELETE permissions OWNER SAJA, server-enforced
 * (`EntityMemberController::setPermission`). Keduanya gerbang PROAKTIF
 * berbeda yang disembunyikan terpisah, bukan dicek dari nama role
 * (`member.role === 'owner'` tidak pernah dipakai untuk WEWENANG — hanya
 * `is_owner` field resmi dipakai, dan itu untuk kepemilikan, bukan
 * wewenang umum, sesuai CLAUDE.md "yang boleh memeriksa slug hanya soal
 * kepemilikan").
 */
/** Label efek izin, dipakai daftar pilihan DAN tombol pemilih (`items`). */
const PERMISSION_EFFECT_ITEMS = [
  { value: "none", label: "Ikuti peran" },
  { value: "grant", label: "Izinkan" },
  { value: "deny", label: "Larang" },
];

export function MemberList({
  ulid,
  members,
  canManageMembers,
  isCurrentUserOwner,
}: {
  ulid: string;
  members: EntityMember[];
  canManageMembers: boolean;
  isCurrentUserOwner: boolean;
}) {
  const [pendingId, setPendingId] = useState<string | null>(null);

  async function handleRemove(member: EntityMember) {
    setPendingId(member.id);
    try {
      await removeMemberAction(ulid, member.id);
      toast.success("Pengelola dikeluarkan");
    } catch {
      toast.error("Gagal mengeluarkan pengelola.");
    } finally {
      setPendingId(null);
    }
  }

  async function handlePermissionChange(member: EntityMember, permission: string, value: string) {
    setPendingId(member.id);
    try {
      if (value === "none") {
        await clearMemberPermissionAction(ulid, member.id, permission);
      } else {
        await setMemberPermissionAction(ulid, member.id, permission, value as "grant" | "deny");
      }
      toast.success("Tersimpan");
    } catch {
      toast.error("Gagal mengubah izin.");
    } finally {
      setPendingId(null);
    }
  }

  function currentEffect(member: EntityMember, permission: string): string {
    return member.permissions?.find((item) => item.permission === permission)?.effect ?? "none";
  }

  return (
    <div className="flex flex-col gap-4">
      {members.map((member) => (
        <div key={member.id} className="rounded-float border border-fc-line p-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <p className="font-medium text-fc-ink">{member.user?.name ?? "Pengguna"}</p>
              <p className="text-fc-body-sm text-fc-muted">{member.user?.email}</p>
            </div>
            <div className="flex flex-wrap items-center gap-1.5">
              {member.is_owner && <Badge>Pemilik</Badge>}
              {member.is_pending && <Badge variant="outline">Undangan tertunda</Badge>}

              {/*
                Owner tidak bisa dikeluarkan (invarian kepemilikan,
                CLAUDE.md) — tombol keluarkan disembunyikan untuk baris
                owner, bukan ditampilkan lalu ditolak server.
              */}
              {canManageMembers && !member.is_owner && (
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  aria-label={`Keluarkan ${member.user?.name ?? "pengelola ini"}`}
                  disabled={pendingId === member.id}
                  onClick={() => handleRemove(member)}
                >
                  <Trash2Icon className="size-4" />
                </Button>
              )}
            </div>
          </div>

          {/*
            Kelola izin per-anggota — hanya owner yang melihat kontrolnya
            sama sekali, dan hanya untuk anggota lain (bukan baris owner
            sendiri, PRD §3.4 "owner tidak bisa dilucuti").
          */}
          {isCurrentUserOwner && !member.is_owner && (
            <div className="mt-4 grid gap-3 border-t border-fc-line pt-4 sm:grid-cols-2">
              {ASSIGNABLE_PERMISSIONS.map((permission) => (
                <div key={permission.slug} className="flex items-center justify-between gap-2">
                  <span className="text-fc-body-sm text-fc-ink-soft">{permission.label}</span>
                  <Select
                    value={currentEffect(member, permission.slug)}
                    items={PERMISSION_EFFECT_ITEMS}
                    onValueChange={(value) =>
                      handlePermissionChange(member, permission.slug, value ?? "none")
                    }
                  >
                    <SelectTrigger size="sm" className="w-32">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">Ikuti peran</SelectItem>
                      <SelectItem value="grant">Izinkan</SelectItem>
                      <SelectItem value="deny">Larang</SelectItem>
                    </SelectContent>
                  </Select>
                </div>
              ))}
            </div>
          )}
        </div>
      ))}
    </div>
  );
}
