"use client";

import { useActionState, useEffect, useState } from "react";
import { toast } from "sonner";
import { UserPlusIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { PasswordInput } from "@/components/ui/password-input";
import { FieldError } from "@/components/ui/field-error";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { createUserAction } from "@/app/admin/pengguna/actions";
import { initialCreateUserFormState } from "@/app/admin/pengguna/form-state";

const ROLE_OPTIONS = [
  { value: "none", label: "Pengguna biasa" },
  { value: "admin", label: "Admin" },
  { value: "super_admin", label: "Super admin" },
];

/**
 * Tambah pengguna dari /admin/pengguna (keputusan user 2026-12-23).
 *
 * Dirender hanya kalau API menyatakan `abilities.can_create_users`.
 * Pilihan role platform hanya muncul kalau `canAssignRole`
 * (`abilities.can_manage_roles`): tanpa itu akun yang dibuat selalu akun
 * biasa, dan API menolak role yang tetap dikirim. Batas sandi minimal 8
 * dan email unik ditegakkan `StoreUserRequest`; pesannya tampil di bawah
 * field, bukan sebagai toast.
 */
export function UserCreateDialog({ canAssignRole }: { canAssignRole: boolean }) {
  const [open, setOpen] = useState(false);
  const [formKey, setFormKey] = useState(0);
  const [role, setRole] = useState("none");
  const [state, formAction, pending] = useActionState(createUserAction, initialCreateUserFormState);

  useEffect(() => {
    if (!state.success) return;
    toast.success(`Akun ${state.createdEmail} dibuat. Email verifikasi sudah dikirim.`);
    queueMicrotask(() => {
      setOpen(false);
      setRole("none");
      setFormKey((key) => key + 1);
    });
  }, [state]);

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger render={<Button variant="accent" />}>
        <UserPlusIcon />
        Tambah pengguna
      </DialogTrigger>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Tambah pengguna</DialogTitle>
          <DialogDescription>
            Akun langsung aktif dengan kata sandi awal dari Anda. Sampaikan kata sandinya secara
            pribadi dan minta pemilik akun menggantinya sesudah masuk.
          </DialogDescription>
        </DialogHeader>

        <form key={formKey} action={formAction} className="flex flex-col gap-4" noValidate>
          {state.message && (
            <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
              {state.message}
            </p>
          )}

          <div>
            <Label htmlFor="new-user-name">Nama lengkap</Label>
            <Input
              id="new-user-name"
              name="name"
              required
              maxLength={255}
              autoComplete="off"
              className="mt-2"
              aria-invalid={Boolean(state.errors.name)}
            />
            <FieldError messages={state.errors.name} />
          </div>

          <div>
            <Label htmlFor="new-user-email">Email</Label>
            <Input
              id="new-user-email"
              name="email"
              type="email"
              required
              maxLength={255}
              autoComplete="off"
              className="mt-2"
              aria-invalid={Boolean(state.errors.email)}
            />
            <FieldError messages={state.errors.email} />
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <Label htmlFor="new-user-password">Kata sandi awal</Label>
              <PasswordInput
                id="new-user-password"
                name="password"
                required
                minLength={8}
                autoComplete="new-password"
                className="mt-2"
                aria-invalid={Boolean(state.errors.password)}
                aria-describedby="new-user-password-hint"
              />
              <p id="new-user-password-hint" className="mt-1 text-fc-body-sm text-fc-muted">
                Minimal 8 karakter.
              </p>
              <FieldError messages={state.errors.password} />
            </div>
            <div>
              <Label htmlFor="new-user-password-confirm">Ulangi kata sandi</Label>
              <PasswordInput
                id="new-user-password-confirm"
                name="password_confirmation"
                required
                autoComplete="new-password"
                className="mt-2"
                aria-invalid={Boolean(state.errors.password_confirmation)}
              />
              <FieldError messages={state.errors.password_confirmation} />
            </div>
          </div>

          {canAssignRole && (
            <div>
              <Label htmlFor="new-user-role">Role platform</Label>
              <Select name="platform_role" value={role} items={ROLE_OPTIONS} onValueChange={(value) => setRole(value ?? "none")}>
                <SelectTrigger id="new-user-role" className="mt-2 w-full" aria-invalid={Boolean(state.errors.platform_role)}>
                  <SelectValue>{ROLE_OPTIONS.find((item) => item.value === role)?.label}</SelectValue>
                </SelectTrigger>
                <SelectContent>
                  {ROLE_OPTIONS.map((item) => (
                    <SelectItem key={item.value} value={item.value}>
                      {item.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <p className="mt-1 text-fc-body-sm text-fc-muted">
                {role === "none"
                  ? "Pengguna biasa bisa membuat dan mengelola entitas sendiri."
                  : role === "admin"
                    ? "Admin mulai dengan izin melihat saja. Atur izin tambahannya sesudah akun dibuat."
                    : "Super admin punya akses penuh ke seluruh platform."}
              </p>
              <FieldError messages={state.errors.platform_role} />
            </div>
          )}

          <DialogFooter className="-mx-0 -mb-0 rounded-none border-0 bg-transparent p-0">
            <Button type="submit" disabled={pending}>
              {pending ? "Membuat akun..." : "Buat akun"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
