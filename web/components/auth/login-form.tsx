"use client";

import { useState, type FormEvent } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Button } from "@/components/ui/button";
import { PasswordInput } from "@/components/ui/password-input";
import { FieldError } from "@/components/ui/field-error";
import { safeLoginNext } from "@/lib/auth/login-next";

type FormState = {
  errors: Record<string, string[]>;
  formMessage: string | null;
  pending: boolean;
};

/**
 * Form login — satu-satunya bagian client di `/masuk`. 401 dari API
 * (email/password salah ATAU akun nonaktif, bentuknya byte-identical,
 * AuthController@login) ditampilkan sebagai satu pesan di atas form,
 * bukan di field tertentu — membedakannya di UI akan membocorkan apa
 * yang sebenarnya API sengaja sembunyikan.
 */
export function LoginForm() {
  const router = useRouter();
  const [state, setState] = useState<FormState>({ errors: {}, formMessage: null, pending: false });

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setState({ errors: {}, formMessage: null, pending: true });

    const form = new FormData(event.currentTarget);
    const body = {
      email: String(form.get("email") ?? ""),
      password: String(form.get("password") ?? ""),
    };

    const res = await fetch("/api/auth/login", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(body),
    });
    const payload = await res.json();

    if (!payload.ok) {
      setState({
        errors: payload.errors ?? {},
        formMessage: payload.message ?? "Gagal masuk. Coba lagi.",
        pending: false,
      });
      return;
    }

    router.push(destinationAfterLogin(payload.redirectTo));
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

      {/* Tautan lupa sandi tampil di baris label (di situ mata mencarinya saat
          sandi gagal), tetapi di DOM ia SESUDAH input: Tab dari email harus
          mendarat di kolom sandi, bukan di tautan. Grid yang memindahkannya
          ke atas secara visual. `min-h-11` menjaga target sentuh ≥44px. */}
      <div className="grid grid-cols-[1fr_auto] items-center gap-x-4">
        <Label htmlFor="password" className="col-start-1 row-start-1">
          Kata sandi
        </Label>
        <div className="col-span-2 row-start-2">
          <PasswordInput
            id="password"
            name="password"
            autoComplete="current-password"
            required
            className="mt-1"
            aria-invalid={Boolean(state.errors.password)}
          />
          <FieldError messages={state.errors.password} />
        </div>
        <Link
          href="/lupa-sandi"
          className="col-start-2 row-start-1 -mr-3 inline-flex min-h-11 items-center rounded-pill px-3 text-fc-body-sm font-medium text-fc-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-0"
        >
          Lupa kata sandi?
        </Link>
      </div>

      <Button type="submit" size="lg" disabled={state.pending} className="w-full">
        {state.pending ? "Memeriksa..." : "Masuk"}
      </Button>
    </form>
  );
}

/**
 * Tujuan sesudah masuk. Daftar tertutup, bukan "path apa pun yang diawali
 * `/`": `?next=` datang dari URL, dan pengalihan terbuka ke tujuan bebas
 * adalah alat phishing. `/sandi-baru` dari server selalu menang (akun
 * dengan kata sandi awal tidak boleh ke mana pun sebelum itu); `?next=`
 * hanya diterima untuk tujuan di `safeLoginNext`.
 */
function destinationAfterLogin(redirectTo: unknown): string {
  if (redirectTo === "/sandi-baru") return "/sandi-baru";

  const next = safeLoginNext(new URLSearchParams(window.location.search).get("next"));
  if (next) return next;

  return redirectTo === "/admin" ? "/admin" : "/dashboard";
}
