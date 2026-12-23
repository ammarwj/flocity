import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { Suspense } from "react";
import { AuthShell } from "@/components/auth/auth-shell";
import { CreatePasswordForm } from "@/components/auth/create-password-form";
import { getCurrentUser } from "@/lib/api/auth";

export const metadata: Metadata = {
  title: "Buat Kata Sandi",
  robots: { index: false, follow: false },
};

/**
 * Akun hasil undangan yang masuk dengan kata sandi awal berakhir di sini:
 * dari halaman masuk (`must_change_password`), atau dari halaman mana pun
 * yang API-nya membalas `password_change_required` (`apiFetchAuthed`).
 * Akun yang sudah punya kata sandi sendiri dipantulkan ke dashboard.
 */
export default function CreatePasswordPage() {
  return (
    <Suspense fallback={null}>
      <CreatePasswordContent />
    </Suspense>
  );
}

async function CreatePasswordContent() {
  const user = await getCurrentUser();
  if (!user.must_change_password) redirect(user.is_platform_staff ? "/admin" : "/dashboard");

  return (
    <AuthShell
      title="Buat kata sandi"
      description="Akun Anda masih memakai kata sandi awal dari undangan. Buat kata sandi sendiri sebelum melanjutkan."
    >
      <p className="mb-6 text-fc-body-sm text-fc-muted">
        Akun: <span className="font-medium text-fc-ink">{user.email}</span>
      </p>
      <CreatePasswordForm endpoint="/api/account/initial-password" submitLabel="Simpan kata sandi" />
    </AuthShell>
  );
}
