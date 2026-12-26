"use client";

import { useState, type FormEvent } from "react";
import { useRouter } from "next/navigation";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { FieldError } from "@/components/ui/field-error";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { PasswordInput } from "@/components/ui/password-input";

/** Ganti email akun yang belum dikonfirmasi. Yang memutuskan boleh tidaknya API. */
export function ChangeEmailForm({ onDone }: { onDone: () => void }) {
  const router = useRouter();
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [message, setMessage] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const email = String(form.get("email") ?? "").trim();
    setPending(true);
    setErrors({});
    setMessage(null);

    try {
      const res = await fetch("/api/account/email", {
        method: "PUT",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ email, current_password: String(form.get("current_password") ?? "") }),
      });
      const payload = (await res.json().catch(() => ({}))) as {
        ok?: boolean;
        message?: string;
        errors?: Record<string, string[]>;
      };

      if (res.ok && payload.ok) {
        toast.success(`Email diganti. Tautan konfirmasi dikirim ke ${email}.`);
        onDone();
        router.refresh();
        return;
      }

      setErrors(payload.errors ?? {});
      if (res.status === 429) setMessage("Terlalu banyak percobaan. Coba lagi satu jam lagi.");
      else if (!payload.errors) setMessage(payload.message ?? "Email belum bisa diganti. Coba lagi.");
    } catch {
      setMessage("Tidak bisa terhubung. Periksa internet Anda, lalu coba lagi.");
    } finally {
      setPending(false);
    }
  }

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-4">
      {message && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {message}
        </p>
      )}
      <div>
        <Label htmlFor="change-email">Email baru</Label>
        <Input
          id="change-email"
          name="email"
          type="email"
          autoComplete="email"
          required
          maxLength={255}
          className="mt-2"
          aria-invalid={Boolean(errors.email)}
        />
        <FieldError messages={errors.email} />
      </div>
      <div>
        <Label htmlFor="change-email-password">Kata sandi Anda</Label>
        <PasswordInput
          id="change-email-password"
          name="current_password"
          autoComplete="current-password"
          required
          className="mt-2"
          aria-invalid={Boolean(errors.current_password)}
        />
        <FieldError messages={errors.current_password} />
      </div>
      <Button type="submit" disabled={pending} className="mt-1 self-start">
        {pending ? "Mengganti..." : "Ganti email"}
      </Button>
    </form>
  );
}

export function ChangeEmailButton() {
  const [open, setOpen] = useState(false);

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger render={<Button variant="link" className="px-3" />}>Ganti email</DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Ganti email</DialogTitle>
          <DialogDescription>Tautan konfirmasi akan dikirim ke alamat yang baru.</DialogDescription>
        </DialogHeader>
        <ChangeEmailForm onDone={() => setOpen(false)} />
      </DialogContent>
    </Dialog>
  );
}
