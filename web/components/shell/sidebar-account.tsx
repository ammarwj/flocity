import Link from "next/link";
import { ShieldIcon } from "lucide-react";
import { LogoutButton } from "@/components/dashboard/logout-button";
import { SidebarTip } from "@/components/shell/app-sidebar";
import { getCurrentUser } from "@/lib/api/auth";
import type { AuthUser } from "@/lib/api/types";

/**
 * Kelas di berkas ini hidup di sini, BUKAN diekspor dari berkas
 * `"use client"`: nilai non-komponen dari modul client sampai ke server
 * sebagai referensi client, bukan string.
 *
 * Semua kelas ditulis UTUH (bukan dirangkai dari variabel): Tailwind hanya
 * memindai teks sumber, jadi kelas hasil rangkaian tidak pernah dibuat CSS-nya.
 *
 * Status ciut sidebar dibaca lewat `group-data-[collapsed=true]/sidebar`
 * (atribut `data-collapsed` di `<aside>` milik `AppSidebar`), jadi blok
 * server ini ikut menyesuaikan tanpa menjadi client component.
 */
const secondaryLinkClass = "flex min-h-11 items-center gap-3 rounded-pill px-3.5 text-fc-nav font-medium whitespace-nowrap text-white/85 transition-colors duration-200 hover:bg-fc-deep-hover hover:text-white lg:group-data-[collapsed=true]/sidebar:justify-center lg:group-data-[collapsed=true]/sidebar:px-0";

const labelClass = "truncate lg:group-data-[collapsed=true]/sidebar:sr-only";

function AccountBlock({ user, crossLink }: { user: AuthUser; crossLink: React.ReactNode }) {
  const initial = user.name.trim().charAt(0).toUpperCase() || "?";
  return (
    <div className="flex flex-col gap-0.5">
      <div className={`px-3.5 py-2 lg:group-data-[collapsed=true]/sidebar:sr-only`}>
        <p className="truncate text-fc-nav font-semibold text-white">{user.name}</p>
        <p className="truncate text-fc-body-sm text-fc-deep-ink">{user.email}</p>
      </div>
      {/* Saat ciut, nama diganti inisial; nama lengkap ada di tooltip. */}
      <SidebarTip label={user.name}>
        <div
          aria-hidden
          className={`mx-auto my-1 hidden size-9 items-center justify-center rounded-pill bg-fc-deep-hover text-fc-nav font-semibold text-white lg:group-data-[collapsed=true]/sidebar:flex`}
        >
          {initial}
        </div>
      </SidebarTip>
      {crossLink}
      <SidebarTip label="Keluar">
        <LogoutButton tone="deep" />
      </SidebarTip>
    </div>
  );
}

/**
 * Blok akun admin. `user` sudah diambil `AdminLayout` untuk gerbangnya.
 *
 * Tanpa tautan "Entitas saya" (keputusan user 2026-12-23): staf platform
 * mengelola direktori, bukan membuat entitas, dan staf memang tidak pernah
 * menulis konten entitas (CLAUDE.md Phase 4). `/dashboard` tetap terbuka
 * lewat URL bagi akun staf yang kebetulan juga pengelola entitas, karena dua
 * sumbu role terpisah; yang dibuang hanya jalan pintasnya di menu.
 */
export function AdminAccount({ user }: { user: AuthUser }) {
  return <AccountBlock user={user} crossLink={null} />;
}

/**
 * Blok akun dashboard. Async (membaca sesi), jadi dipanggil di dalam
 * `<Suspense>` supaya shell dashboard tetap bisa di-prerender.
 * Staf platform mendapat tautan ke `/admin`; flag-nya turunan server.
 */
export async function DashboardAccount() {
  const user = await getCurrentUser();
  return (
    <AccountBlock
      user={user}
      crossLink={
        user.is_platform_staff ? (
          <SidebarTip label="Panel admin">
            <Link href="/admin" className={secondaryLinkClass}>
              <ShieldIcon className="size-[18px] shrink-0" aria-hidden />
              <span className={labelClass}>Panel admin</span>
            </Link>
          </SidebarTip>
        ) : null
      }
    />
  );
}
