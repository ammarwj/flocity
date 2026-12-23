import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { AuthShell } from "@/components/auth/auth-shell";
import { CreatePasswordForm } from "@/components/auth/create-password-form";
import { AcceptInvitationButton } from "@/components/invitations/accept-invitation-button";
import { Button } from "@/components/ui/button";
import { getInvitationLink } from "@/lib/api/invitation-links";
import { getCurrentUser } from "@/lib/api/auth";
import { readAccessToken } from "@/lib/auth/session";
import type { InvitationLink } from "@/lib/api/types";

export const metadata: Metadata = {
  title: "Undangan Pengelola",
  robots: { index: false, follow: false },
};

const aside = {
  heading: "Bantu kelola profil yang dicari orang setiap hari.",
  points: [
    "Perbarui informasi, foto, dan isi entitas dari satu akun",
    "Pemilik entitas yang menentukan apa saja yang boleh Anda ubah",
  ],
};

/**
 * Tujuan tautan di email undangan (`EntityInvitationNotification`).
 *
 * Tiga keadaan, semuanya diputuskan server:
 *   - akun dibuat dari undangan (`needs_password`): buat kata sandi, lalu
 *     langsung ke entitas;
 *   - akun lama, sudah masuk dengan email yang sama: satu tombol terima;
 *   - akun lama, belum masuk (atau masuk sebagai akun lain): masuk dulu,
 *     lalu kembali ke tautan ini.
 * Token tidak berlaku (salah, kedaluwarsa, sudah dipakai) satu pesan saja,
 * karena API pun tidak membedakannya.
 */
export default function InvitationPage(props: PageProps<"/undangan/[token]">) {
  return (
    <Suspense fallback={null}>
      <InvitationContent params={props.params} />
    </Suspense>
  );
}

async function InvitationContent({ params }: Pick<PageProps<"/undangan/[token]">, "params">) {
  const { token } = await params;
  const invitation = await getInvitationLink(token);

  if (!invitation) {
    return (
      <AuthShell
        title="Undangan tidak berlaku"
        description="Tautan ini salah, sudah dipakai, atau sudah lewat masa berlakunya."
        aside={aside}
      >
        <p className="text-fc-body text-fc-ink-soft">
          Minta pemilik entitas mengirim undangan baru. Kalau undangannya sudah Anda terima,
          masuk seperti biasa.
        </p>
        <Button size="lg" variant="outline" className="mt-6 w-full" render={<Link href="/masuk" />}>
          Masuk
        </Button>
      </AuthShell>
    );
  }

  const intro = invitationIntro(invitation);

  if (invitation.needs_password) {
    return (
      <AuthShell title="Buat kata sandi" description={intro} aside={aside}>
        <p className="mb-6 text-fc-body-sm text-fc-muted">
          Akun Anda: <span className="font-medium text-fc-ink">{invitation.email}</span>
        </p>
        <CreatePasswordForm
          endpoint={`/api/invitation-links/${token}/complete`}
          submitLabel="Simpan dan buka entitas"
        />
      </AuthShell>
    );
  }

  const session = (await readAccessToken()) ? await getCurrentUser() : null;
  const sameAccount = session?.email.toLowerCase() === invitation.email.toLowerCase();

  return (
    <AuthShell title="Terima undangan" description={intro} aside={aside}>
      {sameAccount ? (
        <AcceptInvitationButton token={token} />
      ) : (
        <>
          <p className="text-fc-body text-fc-ink-soft">
            {session
              ? `Anda sedang masuk sebagai ${session.email}. Undangan ini untuk ${invitation.email}. Keluar, lalu masuk dengan akun itu.`
              : `Masuk dengan akun ${invitation.email} untuk menerima undangan ini.`}
          </p>
          {!session && (
            <Button
              size="lg"
              className="mt-6 w-full"
              render={<Link href={`/masuk?next=${encodeURIComponent(`/undangan/${token}`)}`} />}
            >
              Masuk untuk menerima
            </Button>
          )}
        </>
      )}
    </AuthShell>
  );
}

function invitationIntro(invitation: InvitationLink): string {
  const entity = invitation.entity.category
    ? `${invitation.entity.name} (${invitation.entity.category})`
    : invitation.entity.name;

  return invitation.invited_by
    ? `${invitation.invited_by} mengundang Anda mengelola ${entity} sebagai operator.`
    : `Anda diundang mengelola ${entity} sebagai operator.`;
}
