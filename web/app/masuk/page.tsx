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
      description="Masukkan email dan kata sandi akun Flo City Anda."
      aside={{
        heading: "Masuk untuk memperbarui profil yang dicari orang setiap hari.",
        points: [
          "Kelola beberapa entitas dari satu akun",
          "Profil, galeri, dan kontak tampil di direktori tanpa perlu login",
        ],
      }}
      footer={
        <>
          {/* `inline-flex min-h-11`: target sentuh ≥44px, diukur di 390px. */}
          Belum punya akun?{" "}
          <Link
            href="/daftar"
            className="inline-flex min-h-11 items-center font-semibold text-fc-primary hover:underline"
          >
            Daftar gratis
          </Link>
        </>
      }
    >
      <LoginForm />
    </AuthShell>
  );
}
