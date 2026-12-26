import { Suspense, type ReactNode } from "react";
import { cookies } from "next/headers";
import { AppSidebar } from "@/components/shell/app-sidebar";
import {
  ENTITY_COOKIE,
  SIDEBAR_COOKIE,
  type SidebarEntity,
} from "@/components/shell/sidebar-pref";
import { SidebarSkeleton } from "@/components/shell/sidebar-skeleton";
import { listEntities } from "@/lib/api/entities";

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
    <ShellFrame
      sidebar={
        <Suspense fallback={<SidebarSkeleton variant={variant} />}>
          <SidebarWithPreference variant={variant} account={account} />
        </Suspense>
      }
    >
      {children}
    </ShellFrame>
  );
}

/** Bingkai admin selama `AdminLayout` memeriksa status staf. */
export function AdminShellSkeleton({ children }: { children: ReactNode }) {
  return <ShellFrame sidebar={<SidebarSkeleton variant="admin" />}>{children}</ShellFrame>;
}

function ShellFrame({ sidebar, children }: { sidebar: ReactNode; children: ReactNode }) {
  return (
    // `data-app-shell` dibaca globals.css: latar <html> ikut biru laut, dan
    // itulah yang terlihat di balik track scrollbar halaman yang transparan.
    <div
      data-app-shell
      className="flex min-h-[calc(100dvh-var(--fc-top-bar))] flex-1 bg-fc-deep max-lg:flex-col"
    >
      {sidebar}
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

  if (variant === "admin") {
    return <AppSidebar variant="admin" account={account} initialCollapsed={collapsed} />;
  }

  // Batas kedua: cookie terbaca seketika, daftar entitas menunggu API. Dipisah
  // supaya kerangkanya sudah selebar pilihan ciut pengguna selama menunggu.
  return (
    <Suspense fallback={<SidebarSkeleton variant="dashboard" collapsed={collapsed} />}>
      <DashboardSidebar
        account={account}
        collapsed={collapsed}
        rememberedEntityId={store.get(ENTITY_COOKIE)?.value ?? null}
      />
    </Suspense>
  );
}

async function DashboardSidebar({
  account,
  collapsed,
  rememberedEntityId,
}: {
  account: ReactNode;
  collapsed: boolean;
  rememberedEntityId: string | null;
}) {
  // Dashboard: pemilih entitas butuh daftar entitas akun ini, supaya menu
  // entitas tetap tampil (dan bisa dipindah) di halaman mana pun — bukan
  // hanya saat URL kebetulan berisi id entitas.
  const { data } = await listEntities();
  const entities: SidebarEntity[] = data.map((entity) => ({
    id: entity.id,
    name: entity.name,
    categoryName: entity.category?.name ?? null,
    tint: entity.category?.tint ?? null,
    isPublished: entity.is_published,
  }));

  return (
    <AppSidebar
      variant="dashboard"
      account={account}
      initialCollapsed={collapsed}
      entities={entities}
      rememberedEntityId={rememberedEntityId}
    />
  );
}
