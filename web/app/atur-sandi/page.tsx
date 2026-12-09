import type { Metadata } from "next";
import { Suspense } from "react";
import { AuthShell } from "@/components/auth/auth-shell";
import { ResetPasswordForm } from "@/components/auth/reset-password-form";

export const metadata: Metadata = {
  title: "Atur Kata Sandi Baru",
  description: "Atur kata sandi baru untuk akun Flo City Anda.",
};

/**
 * `/atur-sandi?token=&email=` — tujuan tautan email reset password
 * (AuthController@resetPassword butuh `token`+`email`+`password`).
 * `searchParams` dibaca di komponen terpisah yang dibungkus `<Suspense>`
 * (Next.js 16 cacheComponents mewajibkan ini supaya shell halaman tetap
 * bisa diprerender — pola sama dengan `app/direktori/page.tsx`).
 */
export default function ResetPasswordPage(props: PageProps<"/atur-sandi">) {
  return (
    <Suspense fallback={null}>
      <ResetPasswordContent searchParams={props.searchParams} />
    </Suspense>
  );
}

async function ResetPasswordContent({
  searchParams,
}: Pick<PageProps<"/atur-sandi">, "searchParams">) {
  const params = await searchParams;
  const token = typeof params.token === "string" ? params.token : "";
  const email = typeof params.email === "string" ? params.email : "";

  if (!token || !email) {
    return (
      <AuthShell
        title="Tautan Tidak Lengkap"
        description="Tautan reset kata sandi ini tidak valid. Minta tautan baru."
      >
        <p className="text-fc-body text-fc-muted">
          Buka kembali email reset kata sandi Anda, atau minta tautan baru dari halaman lupa
          kata sandi.
        </p>
      </AuthShell>
    );
  }

  return (
    <AuthShell title="Atur Kata Sandi Baru" description={`Untuk akun ${email}.`}>
      <ResetPasswordForm token={token} email={email} />
    </AuthShell>
  );
}
