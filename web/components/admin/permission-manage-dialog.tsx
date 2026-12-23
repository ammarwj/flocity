"use client";

import { useCallback, useState } from "react";
import { toast } from "sonner";
import { BanIcon, CircleCheckIcon, CircleMinusIcon, SlidersHorizontalIcon } from "lucide-react";
import { cn } from "@/lib/cn";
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
  clearUserPermissionAction,
  getUserPermissionsAction,
  setUserPermissionAction,
} from "@/app/admin/pengguna/actions";
import {
  countEffective,
  groupPermissions,
  permissionChoice,
  permissionLabel,
  permissionStatus,
  type PermissionChoice,
} from "@/lib/admin/platform-permissions";
import type { AdminUserPermission, AdminUserPermissionList } from "@/lib/api/admin-types";

const CHOICES: { value: PermissionChoice; label: string }[] = [
  { value: "role", label: "Ikuti role" },
  { value: "grant", label: "Izinkan" },
  { value: "deny", label: "Larang" },
];

/**
 * Kelola izin platform per-anggota (keputusan user 2026-12-08).
 *
 * Dialog membaca status SETIAP izin dari API saat dibuka
 * (`GET /api/admin/users/{ulid}/permissions`): dari role, izin khusus,
 * dan hasil akhirnya. Versi sebelumnya hanya punya tiga tombol buta per
 * izin tanpa tahu keadaan sekarang, dan daftarnya ditulis tangan sehingga
 * tertinggal tujuh izin.
 *
 * Tiap izin punya satu kontrol tiga posisi (radio asli, jadi keyboard dan
 * pembaca layar bekerja tanpa kode tambahan). Sesudah setiap perubahan
 * daftar dibaca ulang dari server: nyala-matinya izin adalah jawaban
 * `PermissionResolver`, bukan tebakan dialog ini.
 */
export function PermissionManageDialog({ ulid, userName }: { ulid: string; userName: string }) {
  const [open, setOpen] = useState(false);
  const [list, setList] = useState<AdminUserPermissionList | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [pendingSlug, setPendingSlug] = useState<string | null>(null);

  const load = useCallback(async () => {
    const result = await getUserPermissionsAction(ulid);
    if (result.ok) {
      setList(result.list);
      setLoadError(null);
    } else {
      setLoadError(result.message);
    }
  }, [ulid]);

  function handleOpenChange(next: boolean) {
    setOpen(next);
    if (next) {
      setList(null);
      setLoadError(null);
      void load();
    }
  }

  async function handleChoice(row: AdminUserPermission, choice: PermissionChoice) {
    if (choice === permissionChoice(row)) return;
    setPendingSlug(row.slug);

    const result =
      choice === "role"
        ? await clearUserPermissionAction(ulid, row.slug)
        : await setUserPermissionAction(ulid, row.slug, choice);

    await load();
    setPendingSlug(null);

    if (!result.success) {
      toast.error(result.message ?? "Izin gagal disimpan.");
      return;
    }
    toast.success(`${permissionLabel(row)}: ${CHOICES.find((c) => c.value === choice)!.label.toLowerCase()}`);
  }

  const canManage = list?.meta.can_manage ?? false;
  const roleName = list?.meta.platform_role === "super_admin" ? "Super Admin" : "Admin";

  return (
    <Dialog open={open} onOpenChange={handleOpenChange}>
      <DialogTrigger
        render={
          <Button variant="outline" size="sm" className="min-h-11" aria-label={`Atur izin ${userName}`} />
        }
      >
        <SlidersHorizontalIcon />
        Atur izin
      </DialogTrigger>
      <DialogContent className="flex max-h-[min(88vh,820px)] flex-col sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>Izin {userName}</DialogTitle>
          <DialogDescription className="max-w-[60ch]">
            Setiap izin mengikuti role {roleName}, kecuali Anda mengizinkan atau melarangnya di sini.
            Larangan selalu menang atas role.
          </DialogDescription>
        </DialogHeader>

        {loadError ? (
          <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
            {loadError}
          </p>
        ) : !list ? (
          <p className="py-10 text-center text-fc-body text-fc-muted" aria-live="polite">
            Memuat izin...
          </p>
        ) : (
          <>
            <div className="flex flex-wrap items-baseline justify-between gap-2">
              <p className="text-fc-body text-fc-ink">
                <span className="font-semibold tabular-nums">{countEffective(list.data)}</span>
                {" dari "}
                <span className="tabular-nums">{list.data.length}</span> izin aktif
              </p>
              {!canManage && list.meta.reason && (
                <p className="text-fc-body-sm text-fc-muted">Hanya dapat dilihat.</p>
              )}
            </div>

            {!canManage && list.meta.reason && (
              <p className="rounded-float bg-fc-bg-hero px-4 py-3 text-fc-body-sm text-fc-ink-soft">
                {list.meta.reason}
              </p>
            )}

            <div className="-mr-2 flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto pr-2 pb-1">
              {groupPermissions(list.data).map((group) => (
                <section key={group.key} aria-labelledby={`perm-group-${group.key}`}>
                  <h3 id={`perm-group-${group.key}`} className="mb-2 text-fc-body-sm font-semibold text-fc-ink-soft">
                    {group.title}
                  </h3>
                  <ul className="divide-y divide-fc-line rounded-float border border-fc-line bg-fc-surface">
                    {group.rows.map((row) => (
                      <PermissionRow
                        key={row.slug}
                        row={row}
                        ulid={ulid}
                        disabled={!canManage || !row.delegable || pendingSlug !== null}
                        pending={pendingSlug === row.slug}
                        onChoose={(choice) => handleChoice(row, choice)}
                      />
                    ))}
                  </ul>
                </section>
              ))}
            </div>
          </>
        )}
      </DialogContent>
    </Dialog>
  );
}

function PermissionRow({
  row,
  ulid,
  disabled,
  pending,
  onChoose,
}: {
  row: AdminUserPermission;
  ulid: string;
  disabled: boolean;
  pending: boolean;
  onChoose: (choice: PermissionChoice) => void;
}) {
  const status = permissionStatus(row);
  const current = permissionChoice(row);
  const label = permissionLabel(row);
  const name = `perm-${ulid}-${row.slug}`;
  const StatusIcon = status.tone === "on" ? CircleCheckIcon : status.tone === "denied" ? BanIcon : CircleMinusIcon;

  return (
    <li className="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
      <div className="min-w-0">
        <p className="text-fc-body font-medium text-fc-ink">{label}</p>
        <p
          className={cn(
            "mt-0.5 flex items-center gap-1.5 text-fc-body-sm",
            status.tone === "on" && "text-fc-ok-ink",
            status.tone === "denied" && "text-fc-danger-cta",
            status.tone === "off" && "text-fc-muted"
          )}
        >
          <StatusIcon className="size-4 shrink-0" aria-hidden="true" />
          {pending ? "Menyimpan..." : status.text}
        </p>
      </div>

      {row.delegable && (
        <fieldset disabled={disabled} className="shrink-0 disabled:opacity-60">
          <legend className="sr-only">{label}</legend>
          <div className="flex gap-1 rounded-pill bg-fc-bg p-1">
            {CHOICES.map((choice) => (
              <label
                key={choice.value}
                className={cn(
                  "flex min-h-11 flex-1 cursor-pointer items-center justify-center rounded-pill px-4 text-fc-body-sm font-semibold whitespace-nowrap text-fc-ink-soft transition-colors sm:flex-none",
                  "has-[:focus-visible]:outline-3 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-fc-primary",
                  "has-[:disabled]:cursor-not-allowed",
                  choice.value === "role" && "has-[:checked]:bg-fc-surface has-[:checked]:text-fc-primary has-[:checked]:shadow-fc-btn-outline",
                  choice.value === "grant" && "has-[:checked]:bg-fc-ok-bg has-[:checked]:text-fc-ok-ink",
                  choice.value === "deny" && "has-[:checked]:bg-fc-danger-bg has-[:checked]:text-fc-danger-cta"
                )}
              >
                <input
                  type="radio"
                  name={name}
                  value={choice.value}
                  checked={current === choice.value}
                  onChange={() => onChoose(choice.value)}
                  className="sr-only"
                />
                {choice.label}
              </label>
            ))}
          </div>
        </fieldset>
      )}
    </li>
  );
}
