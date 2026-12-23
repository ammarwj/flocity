"use client";

import { useActionState, useEffect } from "react";
import { toast } from "sonner";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Button } from "@/components/ui/button";
import { FieldError } from "@/components/ui/field-error";
import { inviteMemberAction, type InviteMemberState } from "@/app/dashboard/entitas/[ulid]/anggota/actions";

const initialState: InviteMemberState = { errors: {}, message: null, success: false };

export function InviteMemberForm({ ulid }: { ulid: string }) {
  const action = inviteMemberAction.bind(null, ulid);
  const [state, formAction, pending] = useActionState(action, initialState);

  useEffect(() => {
    if (state.success) toast.success("Undangan dikirim ke email pengelola");
  }, [state.success]);

  return (
    <form action={formAction} className="flex flex-wrap items-end gap-3">
      <div className="flex-1 basis-60">
        <Label htmlFor="invite-email">Email pengelola</Label>
        <Input
          id="invite-email"
          name="email"
          type="email"
          required
          className="mt-2"
          placeholder="nama@contoh.id"
          aria-invalid={Boolean(state.errors.email)}
        />
        <FieldError messages={state.errors.email} />
      </div>
      <div className="flex-1 basis-60">
        <Label htmlFor="invite-name">Nama (opsional)</Label>
        <Input
          id="invite-name"
          name="name"
          type="text"
          maxLength={120}
          className="mt-2"
          placeholder="Untuk akun yang belum terdaftar"
          aria-invalid={Boolean(state.errors.name)}
        />
        <FieldError messages={state.errors.name} />
      </div>
      <Button type="submit" disabled={pending}>
        {pending ? "Mengundang..." : "Undang"}
      </Button>
      {state.message && (
        <p role="alert" className="w-full text-fc-body-sm text-fc-danger-cta">
          {state.message}
        </p>
      )}
    </form>
  );
}
