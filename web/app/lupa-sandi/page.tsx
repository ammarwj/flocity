import type { Metadata } from "next";
import { AuthShell } from "@/components/auth/auth-shell";
import { ForgotPasswordForm } from "@/components/auth/forgot-password-form";

export const metadata: Metadata = {
  title: "Lupa Kata Sandi",
  description: "Minta tautan reset kata sandi akun Flo City Anda.",
};

export default function ForgotPasswordPage() {
  return (
    <AuthShell
      title="Lupa Kata Sandi"
      description="Masukkan email akun Anda, kami kirim tautan untuk mengatur ulang kata sandi."
    >
      <ForgotPasswordForm />
    </AuthShell>
  );
}
