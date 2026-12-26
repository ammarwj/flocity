import type { Metadata } from "next";
import Image from "next/image";
import Link from "next/link";
import { Suspense } from "react";
import { ImageIcon, PlusIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { listEntities } from "@/lib/api/entities";
import { getCurrentUser } from "@/lib/api/auth";
import { ChangeEmailButton } from "@/components/auth/change-email";
import { ResendVerificationButton } from "@/components/auth/resend-verification-button";
import { InvitationList } from "@/components/dashboard/invitation-list";
import { listPendingInvitations } from "@/lib/api/invitations";
import { formatTanggal } from "@/lib/utils";
import { tintOrDefault } from "@/lib/tint-contrast";
import type { EntityDashboard } from "@/lib/api/types";
import { PageHeader } from "@/components/shell/page-header";

export const metadata: Metadata = {
  title: "Entitas Saya",
};

/**
 * Daftar entitas milik akun (PRD §3.3 "satu akun, banyak entitas").
 * Server component penuh. `apiFetchAuthed` membaca cookie httpOnly —
 * dengan `cacheComponents` itu wajib terjadi di dalam `<Suspense>` supaya
 * shell halaman (judul, tombol tambah) tetap bisa diprerender dan hanya
 * daftar entitas yang stream saat request (sama pola dengan
 * `app/direktori/page.tsx`).
 *
 * Tiap kartu adalah miniatur kepala profil publik entitas itu sendiri —
 * cover (atau tint kategori), logo menumpang di tepinya — supaya pemilik
 * beberapa entitas mengenali masing-masing dari wajahnya, bukan dari
 * deretan kartu teks yang seragam.
 */
export default function DashboardPage() {
  return (
    <div className="fc-page">
      <PageHeader
        title="Entitas saya"
        description="Pilih entitas untuk mengubah profil, lokasi, kontak, dan isinya."
        actions={
          <Button variant="accent" render={<Link href="/dashboard/entitas/baru" />}>
            <PlusIcon />
            Tambah entitas
          </Button>
        }
      />

      <Suspense fallback={null}>
        <EmailNotice />
      </Suspense>

      <Suspense fallback={null}>
        <PendingInvitations />
      </Suspense>

      <Suspense fallback={<EntityListFallback />}>
        <EntityList />
      </Suspense>
    </div>
  );
}

/**
 * Email belum dikonfirmasi → satu-satunya tempat di web untuk meminta
 * tautan baru (halaman `/verifikasi-email` mengarahkan ke sini sesudah
 * masuk). Flag `email_verified` turunan server, bukan dihitung di sini.
 */
async function EmailNotice() {
  const user = await getCurrentUser();
  if (user.email_verified) return null;

  return (
    <div className="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-float bg-fc-bg-hero px-5 py-4">
      <div className="min-w-0 max-w-[60ch]">
        <p className="text-fc-body font-semibold text-fc-ink">Email Anda belum dikonfirmasi</p>
        <p className="mt-0.5 text-fc-body-sm text-fc-ink-soft">
          Buka email dari Flocity yang dikirim ke {user.email}, lalu tekan &quot;Konfirmasi email&quot;.
          Email harus dikonfirmasi sebelum Anda memublikasikan profil.
        </p>
      </div>
      <div className="flex flex-wrap items-center gap-x-2 gap-y-3">
        <ChangeEmailButton />
        {/* `key`: status "sudah dikirim" milik alamat lama tidak ikut ke alamat baru. */}
        <ResendVerificationButton key={user.email} variant="outline" />
      </div>
    </div>
  );
}

/**
 * Undangan pengelola yang belum dijawab. Di atas daftar entitas karena
 * entitas itu belum ada di daftar sampai undangannya diterima: tanpa
 * panel ini, orang yang diundang tidak punya jalan untuk menerimanya.
 */
async function PendingInvitations() {
  const invitations = await listPendingInvitations();
  if (invitations.length === 0) return null;

  return (
    <InvitationList
      rows={invitations.map((invitation) => ({
        id: invitation.id,
        entityName: invitation.entity.name,
        category: invitation.entity.category,
        invitedBy: invitation.invited_by,
        invitedLabel: formatTanggal(invitation.invited_at),
      }))}
    />
  );
}

const GRID = "mt-7 grid gap-[18px] grid-cols-[repeat(auto-fill,minmax(300px,1fr))] max-[400px]:grid-cols-1";

/**
 * Kerangka daftar entitas. Susunan dan ukurannya mengikuti `EntityTile`
 * (cover 96px, logo menumpang, nama, kategori, status) supaya halaman tidak
 * melompat saat datanya datang. Denyutnya CSS karena tampil sebelum
 * JavaScript siap; `globals.css` mematikannya untuk `prefers-reduced-motion`.
 */
function EntityListFallback() {
  return (
    <div role="status">
      <span className="sr-only">Memuat daftar entitas</span>
      <div aria-hidden className={`${GRID} animate-pulse`}>
        {[0, 1, 2].map((item) => (
          <div key={item} className="overflow-hidden rounded-card bg-fc-surface shadow-fc-card">
            <div className="relative h-24 bg-fc-tint-default">
              <div className="absolute -bottom-7 left-5 size-14 rounded-icon border-[3px] border-fc-surface bg-fc-line" />
            </div>
            <div className="px-5 pt-10 pb-5">
              <div className="flex h-6.5 items-center">
                <div className="h-4 w-3/5 rounded-pill bg-fc-line" />
              </div>
              <div className="mt-1 flex h-5.25 items-center">
                <div className="h-3 w-2/5 rounded-pill bg-fc-bg-hero" />
              </div>
              <div className="flex h-9.25 items-end pt-4">
                <div className="mb-1 h-3 w-1/2 rounded-pill bg-fc-bg-hero" />
              </div>
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}

async function EntityList() {
  const { data: entities } = await listEntities();

  if (entities.length === 0) {
    return <EmptyEntities />;
  }

  return (
    <ul className={GRID}>
      {entities.map((entity) => (
        <li key={entity.id}>
          <EntityTile entity={entity} />
        </li>
      ))}
    </ul>
  );
}

/**
 * Belum punya entitas. Sisi kanan memperlihatkan bentuk kartu yang akan
 * muncul di halaman ini, jadi susunannya mengikuti `EntityTile`. Tombolnya
 * biru karena aksen kuning halaman sudah dipakai "Tambah entitas".
 */
function EmptyEntities() {
  return (
    <section className="mt-7 grid overflow-hidden rounded-panel bg-fc-surface shadow-fc-card min-[900px]:grid-cols-2">
      <div className="flex flex-col items-start justify-center px-12 py-14 max-[900px]:px-6 max-[900px]:py-8">
        <h2 className="text-[28px] leading-[1.15] font-bold tracking-[-0.8px] text-fc-ink">
          Buat entitas pertama Anda
        </h2>
        <p className="mt-3 max-w-[44ch] text-fc-body text-fc-ink-soft">
          Cukup nama dan kategori untuk mulai. Profil tersimpan sebagai draf sampai Anda
          memublikasikannya.
        </p>
        <Button size="lg" className="mt-7" render={<Link href="/dashboard/entitas/baru" />}>
          Buat entitas
        </Button>
      </div>

      <div
        aria-hidden="true"
        className="grid place-items-center bg-fc-bg-hero px-12 py-12 max-[900px]:px-6 max-[900px]:py-8"
      >
        <div className="w-full max-w-[340px] overflow-hidden rounded-card bg-fc-surface shadow-fc-float">
          <div className="relative h-24 bg-fc-icon-tint-2">
            <div className="absolute -bottom-7 left-5 grid size-14 place-items-center rounded-icon border-[3px] border-fc-surface bg-fc-tint-default text-fc-primary shadow-fc-btn-outline">
              <ImageIcon className="size-5" />
            </div>
          </div>
          <div className="px-5 pt-10 pb-5">
            <p className="text-fc-h3-card font-semibold text-fc-ink">Nama entitas Anda</p>
            <p className="mt-1 text-fc-body-sm text-fc-muted">Kategori</p>
            <p className="mt-4 inline-flex items-center gap-2 text-fc-body-sm font-medium text-fc-ink-soft">
              <span className="size-2 rounded-full bg-fc-ok-ink" />
              Tampil di direktori
            </p>
          </div>
        </div>
      </div>
    </section>
  );
}

function EntityTile({ entity }: { entity: EntityDashboard }) {
  const tint = tintOrDefault(entity.category?.tint);
  const cover = entity.cover?.url ?? null;
  const logo = entity.logo?.url ?? null;

  return (
    <Link
      href={`/dashboard/entitas/${entity.id}`}
      className="group flex h-full flex-col overflow-hidden rounded-card bg-fc-surface shadow-fc-card transition-transform duration-200 hover:-translate-y-1 focus-visible:-translate-y-1"
    >
      <div className="relative h-24 shrink-0" style={{ backgroundColor: tint }}>
        {cover && (
          <Image src={cover} alt="" fill sizes="(min-width: 900px) 400px, 100vw" className="object-cover" />
        )}
        <div className="absolute -bottom-7 left-5 size-14 overflow-hidden rounded-icon border-[3px] border-fc-surface bg-fc-tint-default shadow-fc-btn-outline">
          {logo ? (
            <Image src={logo} alt="" fill sizes="56px" className="object-cover" />
          ) : (
            <span className="grid size-full place-items-center text-[22px] font-extrabold text-fc-ink">
              {entity.name.trim().charAt(0).toUpperCase()}
            </span>
          )}
        </div>
      </div>

      <div className="flex flex-1 flex-col px-5 pt-10 pb-5">
        <h2 className="text-fc-h3-card font-semibold text-fc-ink group-hover:text-fc-primary">
          {entity.name}
        </h2>
        <p className="mt-1 text-fc-body-sm text-fc-muted">
          {[entity.category?.name, entity.plan ? `Paket ${entity.plan.name}` : null]
            .filter(Boolean)
            .join(", ")}
        </p>

        <div className="mt-auto flex flex-wrap items-center gap-x-3 gap-y-1.5 pt-4">
          <span className="inline-flex items-center gap-2 text-fc-body-sm font-medium text-fc-ink-soft">
            <span
              aria-hidden
              className={`size-2 rounded-full ${entity.is_published ? "bg-fc-ok-ink" : "bg-fc-step"}`}
            />
            {entity.is_published
              ? "Tampil di direktori"
              : entity.status === "suspended"
                ? "Ditangguhkan admin"
                : "Draf, belum terlihat warga"}
          </span>
          {entity.verification_status === "verified" && <Badge variant="ok">Terverifikasi</Badge>}
        </div>
      </div>
    </Link>
  );
}
