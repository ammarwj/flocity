import { Suspense } from "react";
import { AppShell } from "@/components/shell/app-shell";
import { DashboardAccount } from "@/components/shell/sidebar-account";

/**
 * Layout dashboard — server component, membungkus seluruh `/dashboard/*`
 * dengan bingkai aplikasi (sidebar). Tidak ada pengecekan sesi di sini:
 * setiap halaman anak memanggil `apiFetchAuthed` sendiri, yang sudah
 * redirect ke `/masuk` tanpa sesi (lib/api/authed-client.ts) — satu
 * penjawab, bukan dua (layout + page).
 *
 * Menu satu entitas (Profil, Galeri, Tagihan, …) dibaca sidebar dari URL,
 * jadi halaman entitas tidak lagi memasang navigasinya sendiri.
 */
export default function DashboardLayout({ children }: LayoutProps<"/dashboard">) {
  return (
    <AppShell
      variant="dashboard"
      account={
        <Suspense fallback={<div className="h-[148px]" />}>
          <DashboardAccount />
        </Suspense>
      }
    >
      {children}
    </AppShell>
  );
}
