"use client";

import { useState, type FormEvent } from "react";
import { useRouter } from "next/navigation";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Button } from "@/components/ui/button";
import { FieldError } from "@/components/ui/field-error";

/**
 * `token`/`email` datang dari query string tautan email (dibaca di server
 * component pemanggil, diturunkan sebagai props) — tidak pernah diketik
 * manual oleh user, jadi tidak ada field terlihat untuk keduanya, hanya
 * input hidden.
 */
export function ResetPasswordForm({ token, email }: { token: string; email: string }) {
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
    const body = {
      token,
      email,
      password: String(form.get("password") ?? ""),
      password_confirmation: String(form.get("password_confirmation") ?? ""),
    };

    const res = await fetch("/api/auth/reset-password", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(body),
    });
    const payload = await res.json();

    if (!payload.ok) {
      setErrors(payload.errors ?? {});
      setFormMessage(payload.message ?? "Gagal mengubah kata sandi.");
      setPending(false);
      return;
    }

    router.push("/masuk");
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
        <Input
          id="password"
          name="password"
          type="password"
          autoComplete="new-password"
          required
          minLength={8}
          className="mt-2"
          aria-invalid={Boolean(errors.password)}
        />
        <FieldError messages={errors.password} />
      </div>

      <div>
        <Label htmlFor="password_confirmation">Ulangi kata sandi baru</Label>
        <Input
          id="password_confirmation"
          name="password_confirmation"
          type="password"
          autoComplete="new-password"
          required
          minLength={8}
          className="mt-2"
        />
      </div>

      <Button type="submit" size="lg" disabled={pending} className="w-full">
        {pending ? "Menyimpan..." : "Ubah Kata Sandi"}
      </Button>
    </form>
  );
}
