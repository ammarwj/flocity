import { Suspense, type ReactNode } from "react";
import { redirect } from "next/navigation";
import { AdminTableSkeleton } from "@/components/admin/page-skeletons";
import { AdminShellSkeleton, AppShell } from "@/components/shell/app-shell";
import { AdminAccount } from "@/components/shell/sidebar-account";
import { getCurrentUser } from "@/lib/api/auth";

/**
 * Gerbang dashboard admin platform. `apiFetchAuthed` (dipanggil lewat
 * `getCurrentUser`) sudah redirect ke `/masuk` tanpa sesi — lapis di sini
 * HANYA menolak user yang punya sesi tapi BUKAN staf platform
 * (`is_platform_staff`, flag turunan dari `AuthUserResource`, bukan
 * `platform_role_id` mentah).
 *
 * `is_platform_staff` tidak membedakan super_admin dari admin — route
 * `/api/admin/*` sendiri sudah menggerbangi lewat `platform.staff` +
 * permission spesifik per endpoint, dan tiap halaman admin di bawah ini
 * menangkap 403 dari situ. Layout ini cuma menghalau yang jelas bukan
 * staf sama sekali, bukan menebak wewenang granular (CLAUDE.md "wewenang
 * datang dari izin per-anggota, bukan dari nama role").
 *
 * Gerbangnya di dalam `<Suspense>` supaya bingkainya langsung tampil. Isi
 * halaman tetap tidak terkirim sebelum gerbang lolos: `children` baru ikut
 * dirender kalau `AdminGate` mengembalikannya.
 */
export default function AdminLayout({ children }: LayoutProps<"/admin">) {
  return (
    <Suspense
      fallback={
        <AdminShellSkeleton>
          <AdminTableSkeleton />
        </AdminShellSkeleton>
      }
    >
      <AdminGate>{children}</AdminGate>
    </Suspense>
  );
}

async function AdminGate({ children }: { children: ReactNode }) {
  const user = await getCurrentUser();

  if (!user.is_platform_staff) {
    redirect("/dashboard");
  }

  return (
    <AppShell variant="admin" account={<AdminAccount user={user} />}>
      {children}
    </AppShell>
  );
}
