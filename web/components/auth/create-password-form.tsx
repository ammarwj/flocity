"use client";

import { useState, type FormEvent } from "react";
import { useRouter } from "next/navigation";
import { Label } from "@/components/ui/label";
import { Button } from "@/components/ui/button";
import { PasswordInput } from "@/components/ui/password-input";
import { FieldError } from "@/components/ui/field-error";

/**
 * "Buat kata sandi" untuk akun yang dibuat dari undangan. Dipakai dua
 * halaman dengan `endpoint` berbeda:
 *   - `/undangan/{token}` → `/api/invitation-links/{token}/complete`
 *   - `/sandi-baru`       → `/api/account/initial-password`
 * Keduanya membalas `{ ok, redirectTo }`; tujuan sesudah berhasil
 * ditentukan server (entitas yang dikelola, atau dashboard), bukan di sini.
 */
export function CreatePasswordForm({ endpoint, submitLabel }: { endpoint: string; submitLabel: string }) {
  const router = useRouter();
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [formMessage, setFormMessage] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    setErrors({});
    setFormMessage(null);

    const form = new FormData(event.currentTarget);
    const res = await fetch(endpoint, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        password: String(form.get("password") ?? ""),
        password_confirmation: String(form.get("password_confirmation") ?? ""),
      }),
    });
    const payload = (await res.json().catch(() => ({}))) as {
      ok?: boolean;
      message?: string;
      errors?: Record<string, string[]>;
      redirectTo?: string;
    };

    if (!payload.ok) {
      setErrors(payload.errors ?? {});
      setFormMessage(payload.errors ? null : (payload.message ?? "Gagal menyimpan kata sandi."));
      setPending(false);
      return;
    }

    router.push(payload.redirectTo?.startsWith("/") ? payload.redirectTo : "/dashboard");
    router.refresh();
  }

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-5">
      {formMessage && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {formMessage}
        </p>
      )}

      <div>
        <Label htmlFor="password">Kata sandi baru</Label>
        <PasswordInput
          id="password"
          name="password"
          autoComplete="new-password"
          required
          minLength={8}
          className="mt-2"
          aria-invalid={Boolean(errors.password)}
        />
        <p className="mt-1.5 text-fc-body-sm text-fc-muted">Minimal 8 karakter.</p>
        <FieldError messages={errors.password} />
      </div>

      <div>
        <Label htmlFor="password_confirmation">Ulangi kata sandi baru</Label>
        <PasswordInput
          id="password_confirmation"
          name="password_confirmation"
          autoComplete="new-password"
          required
          minLength={8}
          className="mt-2"
          aria-invalid={Boolean(errors.password_confirmation)}
        />
        <FieldError messages={errors.password_confirmation} />
      </div>

      <Button type="submit" size="lg" disabled={pending} className="w-full">
        {pending ? "Menyimpan..." : submitLabel}
      </Button>
    </form>
  );
}
