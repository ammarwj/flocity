"use client";

import { useState, type FormEvent } from "react";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Button } from "@/components/ui/button";

/**
 * API selalu membalas pesan sukses generik, email ada atau tidak
 * (AuthController@forgotPassword — anti-enumeration). UI di sini
 * menampilkan pesan itu sebagai state "terkirim", tidak pernah
 * mengarahkan ulang ke form — tidak ada "coba lagi" yang masuk akal
 * ketika serverSudah selalu bilang berhasil.
 */
export function ForgotPasswordForm() {
  const [sent, setSent] = useState(false);
  const [pending, setPending] = useState(false);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);

    const form = new FormData(event.currentTarget);
    await fetch("/api/auth/forgot-password", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ email: String(form.get("email") ?? "") }),
    });

    setPending(false);
    setSent(true);
  }

  if (sent) {
    return (
      <p className="rounded-float bg-fc-ok-bg px-4 py-3 text-fc-body text-fc-ok-ink">
        Jika email terdaftar, tautan reset kata sandi telah dikirim. Periksa kotak masuk Anda.
      </p>
    );
  }

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-5">
      <div>
        <Label htmlFor="email">Email</Label>
        <Input id="email" name="email" type="email" autoComplete="email" required className="mt-2" />
      </div>

      <Button type="submit" size="lg" disabled={pending} className="w-full">
        {pending ? "Mengirim..." : "Kirim tautan reset"}
      </Button>
    </form>
  );
}
