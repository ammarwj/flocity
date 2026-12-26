"use client";

import { useState, type FormEvent } from "react";
import { useRouter } from "next/navigation";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Button } from "@/components/ui/button";
import { PasswordInput } from "@/components/ui/password-input";
import { FieldError } from "@/components/ui/field-error";

type FormState = {
  errors: Record<string, string[]>;
  formMessage: string | null;
  pending: boolean;
};

/**
 * Form register. 422 dari `RegisterRequest` (name/email/password) muncul
 * per field; error lain (jaringan, 500) muncul sebagai satu pesan di atas
 * form — sama pola dengan `LoginForm`.
 */
export function RegisterForm() {
  const router = useRouter();
  const [state, setState] = useState<FormState>({ errors: {}, formMessage: null, pending: false });

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setState({ errors: {}, formMessage: null, pending: true });

    const form = new FormData(event.currentTarget);
    const body = {
      name: String(form.get("name") ?? ""),
      email: String(form.get("email") ?? ""),
      password: String(form.get("password") ?? ""),
      password_confirmation: String(form.get("password_confirmation") ?? ""),
    };

    const res = await fetch("/api/auth/register", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(body),
    });
    const payload = await res.json();

    if (!payload.ok) {
      setState({
        errors: payload.errors ?? {},
        formMessage: payload.errors ? null : payload.message ?? "Gagal daftar. Coba lagi.",
        pending: false,
      });
      return;
    }

    router.push("/dashboard");
    router.refresh();
  }

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-5">
      {state.formMessage && (
        <p
          role="alert"
          className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta"
        >
          {state.formMessage}
        </p>
      )}

      <div>
        <Label htmlFor="name">Nama</Label>
        <Input
          id="name"
          name="name"
          autoComplete="name"
          required
          className="mt-2"
          aria-invalid={Boolean(state.errors.name)}
        />
        <FieldError messages={state.errors.name} />
      </div>

      <div>
        <Label htmlFor="email">Email</Label>
        <Input
          id="email"
          name="email"
          type="email"
          autoComplete="email"
          required
          className="mt-2"
          aria-invalid={Boolean(state.errors.email)}
        />
        <FieldError messages={state.errors.email} />
      </div>

      <div>
        <Label htmlFor="password">Kata sandi</Label>
        <PasswordInput
          id="password"
          name="password"
          autoComplete="new-password"
          required
          minLength={8}
          className="mt-2"
          aria-invalid={Boolean(state.errors.password)}
        />
        <FieldError messages={state.errors.password} />
      </div>

      <div>
        <Label htmlFor="password_confirmation">Ulangi kata sandi</Label>
        <PasswordInput
          id="password_confirmation"
          name="password_confirmation"
          autoComplete="new-password"
          required
          minLength={8}
          className="mt-2"
          aria-invalid={Boolean(state.errors.password_confirmation)}
        />
        <FieldError messages={state.errors.password_confirmation} />
      </div>

      <Button type="submit" size="lg" disabled={state.pending} className="w-full">
        {state.pending ? "Mendaftarkan..." : "Daftar Gratis"}
      </Button>
    </form>
  );
}
