import type { Metadata } from "next";
import Link from "next/link";
import { AuthShell } from "@/components/auth/auth-shell";
import { LoginForm } from "@/components/auth/login-form";

export const metadata: Metadata = {
  title: "Masuk",
  description: "Masuk ke akun Flo City untuk mengelola entitas Anda.",
};

/** Server shell + form client kecil (CLAUDE.md "use client sesempit mungkin"). */
export default function LoginPage() {
  return (
    <AuthShell
      title="Masuk"
      description="Kelola entitas Anda di Flo City."
      footer={
        <>
          {/*
            `inline-flex min-h-11`: CLAUDE.md "target sentuh ≥44px".
            Tinggi alami baris teks ini 16px, dan dua tautan yang
            bertumpuk sedekat itu saling tersenggol di ibu jari. Diukur
            lewat CDP di 390px, bukan ditaksir.
          */}
          Belum punya akun?{" "}
          <Link
            href="/daftar"
            className="inline-flex min-h-11 items-center font-medium text-fc-primary hover:underline"
          >
            Daftar gratis
          </Link>
          <div>
            <Link
              href="/lupa-sandi"
              className="inline-flex min-h-11 items-center font-medium text-fc-primary hover:underline"
            >
              Lupa kata sandi?
            </Link>
          </div>
        </>
      }
    >
      <LoginForm />
    </AuthShell>
  );
}
