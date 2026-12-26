import type { ReactNode } from "react";
import { cn } from "@/lib/cn";

/**
 * Potongan kerangka muat untuk halaman di dalam bingkai aplikasi, dipakai
 * `components/dashboard/page-skeletons.tsx` dan
 * `components/admin/page-skeletons.tsx`.
 *
 * Denyutnya CSS, bukan Motion: kerangka tampil sebelum JavaScript siap, dan
 * `globals.css` mematikannya untuk `prefers-reduced-motion`.
 */
export function Pulse({ className, children }: { className?: string; children: ReactNode }) {
  return (
    <div role="status">
      <span className="sr-only">Memuat halaman</span>
      <div aria-hidden className={cn("mt-7 animate-pulse", className)}>
        {children}
      </div>
    </div>
  );
}

export function Bar({ className }: { className?: string }) {
  return <div className={cn("h-3 rounded-pill bg-fc-bg-hero", className)} />;
}

export function Card({ className, children }: { className?: string; children: ReactNode }) {
  return (
    <div className={cn("rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5", className)}>
      {children}
    </div>
  );
}

export function Heading() {
  return (
    <>
      <Bar className="h-4 w-40 bg-fc-line" />
      <Bar className="mt-3 w-3/5" />
    </>
  );
}

export function Fields({ count, className }: { count: number; className?: string }) {
  return (
    <div className={cn("grid gap-5", className)}>
      {Array.from({ length: count }, (_, i) => (
        <div key={i}>
          <Bar className="w-24 bg-fc-line" />
          <Bar className="mt-2.5 h-11" />
        </div>
      ))}
    </div>
  );
}

export function Rows({ count, thumb = false }: { count: number; thumb?: boolean }) {
  return (
    <div className="mt-6">
      {Array.from({ length: count }, (_, i) => (
        <div key={i} className="flex items-center gap-4 border-b border-fc-line py-4 last:border-b-0">
          {thumb && <div className="size-14 shrink-0 rounded-icon bg-fc-tint-default" />}
          <div className="min-w-0 flex-1">
            <Bar className="h-4 w-2/5 bg-fc-line" />
            <Bar className="mt-2.5 w-3/5" />
          </div>
          <Bar className="h-9 w-20 shrink-0" />
        </div>
      ))}
    </div>
  );
}
