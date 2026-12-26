import { Suspense } from "react";
import { AppShell } from "@/components/shell/app-shell";
import { DashboardAccount } from "@/components/shell/sidebar-account";
import { AccountSkeleton } from "@/components/shell/sidebar-skeleton";
import { ImpersonationBanner } from "@/components/shell/impersonation-banner";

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
    <>
      {/* Bilah "masuk sebagai": di layout, bukan per halaman, supaya tidak ada
          satu halaman dashboard pun yang lupa memasangnya; DI LUAR AppShell
          supaya ia paling atas, di atas sidebar dan bilah atas ponsel. */}
      <Suspense fallback={null}>
        <ImpersonationBanner />
      </Suspense>
      <AppShell
        variant="dashboard"
        account={
          <Suspense fallback={<AccountSkeleton />}>
            <DashboardAccount />
          </Suspense>
        }
      >
        {children}
      </AppShell>
    </>
  );
}
