import type { Metadata } from "next";
import Link from "next/link";
import { AuthShell } from "@/components/auth/auth-shell";
import { RegisterForm } from "@/components/auth/register-form";

export const metadata: Metadata = {
  title: "Daftar Gratis",
  description: "Buat akun Flo City gratis untuk mendaftarkan entitas Anda.",
};

export default function RegisterPage() {
  return (
    <AuthShell
      title="Daftar Gratis"
      description="Satu akun untuk mengelola banyak entitas di Flo City."
      footer={
        <>
          {/* `inline-flex min-h-11`: target sentuh ≥44px, sama dengan /masuk. */}
          Sudah punya akun?{" "}
          <Link
            href="/masuk"
            className="inline-flex min-h-11 items-center font-medium text-fc-primary hover:underline"
          >
            Masuk
          </Link>
        </>
      }
    >
      <RegisterForm />
    </AuthShell>
  );
}
