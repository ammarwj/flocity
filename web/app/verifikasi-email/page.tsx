import type { Metadata } from "next";
import { Suspense } from "react";
import { AuthShell } from "@/components/auth/auth-shell";
import { VerifyEmailPanel } from "@/components/auth/verify-email-panel";
import { readAccessToken } from "@/lib/auth/session";
import { parseVerifyLink } from "@/lib/auth/verify-link";

export const metadata: Metadata = {
  title: "Konfirmasi Email",
  description: "Konfirmasi alamat email akun Flocity Anda.",
  robots: { index: false, follow: false },
};

const aside = {
  heading: "Satu langkah terakhir sebelum akun Anda siap.",
  points: [
    "Email yang terkonfirmasi dipakai untuk memulihkan akun",
    "Pemberitahuan langganan dan tagihan dikirim ke alamat ini",
  ],
};

/**
 * `/verifikasi-email?id&hash&expires&signature` — tujuan tombol di email
 * verifikasi (`AppServiceProvider::verifyEmailUrl()` di API). Halaman
 * ini tidak memverifikasi saat dirender server; `VerifyEmailPanel` yang
 * mengirim POST dari browser. `searchParams` dan cookie dibaca di dalam
 * `<Suspense>` (Next.js 16 cacheComponents), pola `app/atur-sandi`.
 */
export default function VerifyEmailPage(props: PageProps<"/verifikasi-email">) {
  return (
    <Suspense fallback={null}>
      <VerifyEmailContent searchParams={props.searchParams} />
    </Suspense>
  );
}

async function VerifyEmailContent({
  searchParams,
}: Pick<PageProps<"/verifikasi-email">, "searchParams">) {
  const [params, token] = await Promise.all([searchParams, readAccessToken()]);
  const link = parseVerifyLink(params);

  if (!link) {
    return (
      <AuthShell
        title="Tautan tidak lengkap"
        description="Alamat yang terbuka bukan tautan konfirmasi yang utuh."
        aside={aside}
      >
        <p className="text-fc-body text-fc-ink-soft">
          Tekan tombol &quot;Konfirmasi email&quot; langsung dari email Flocity. Kalau Anda
          menyalin alamatnya, pastikan tidak ada bagian yang terpotong.
        </p>
      </AuthShell>
    );
  }

  return (
    <AuthShell title="Konfirmasi email" description="Dari tautan di email pendaftaran Flocity Anda." aside={aside}>
      <VerifyEmailPanel link={link} hasSession={token !== null} />
    </AuthShell>
  );
}
