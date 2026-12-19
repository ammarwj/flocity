import { Suspense, type ReactNode } from "react";
import { cookies } from "next/headers";
import { AppSidebar } from "@/components/shell/app-sidebar";
import { SIDEBAR_COOKIE } from "@/components/shell/sidebar-pref";

/**
 * Bingkai aplikasi di balik login (skill design-system §1 "Bingkai aplikasi"):
 * seluruh layar biru laut, konten berupa lembar terang yang membulat di
 * atasnya. Server component; hanya `AppSidebar` yang client.
 *
 * Sidebar dibungkus `<Suspense>` karena dua hal dinamis: `usePathname` pada
 * route dinamis (`/dashboard/entitas/[ulid]`) dan cookie preferensi ciut.
 * Cookie dibaca DI SERVER supaya render pertama sudah selebar yang benar —
 * membacanya di client sesudah hidrasi membuat sidebar melompat dari lebar
 * ke ciut di setiap muat halaman.
 */
export function AppShell({
  variant,
  account,
  children,
}: {
  variant: "admin" | "dashboard";
  account: ReactNode;
  children: ReactNode;
}) {
  return (
    <div className="flex min-h-dvh flex-1 bg-fc-deep max-lg:flex-col">
      <Suspense fallback={<div className="h-[72px] shrink-0 lg:h-dvh lg:w-[76px]" />}>
        <SidebarWithPreference variant={variant} account={account} />
      </Suspense>
      <main className="min-w-0 flex-1 bg-fc-bg max-lg:rounded-t-card lg:my-3 lg:mr-3 lg:rounded-panel">
        {children}
      </main>
    </div>
  );
}

async function SidebarWithPreference({
  variant,
  account,
}: {
  variant: "admin" | "dashboard";
  account: ReactNode;
}) {
  const store = await cookies();
  const collapsed = store.get(SIDEBAR_COOKIE)?.value === "collapsed";
  return <AppSidebar variant={variant} account={account} initialCollapsed={collapsed} />;
}
