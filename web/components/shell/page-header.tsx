import type { ReactNode } from "react";

/**
 * Kepala halaman di dalam bingkai aplikasi (skill design-system §4
 * "Halaman aplikasi"). Judul menyebut BAGIAN ("Galeri", "Kontak"), bukan nama
 * entitas: nama entitas sudah tertulis di kartu pemilih sidebar, dan judul
 * yang sama di 13 halaman tidak memberi tahu sedang berada di mana.
 */
export function PageHeader({
  title,
  description,
  actions,
}: {
  title: string;
  description?: ReactNode;
  actions?: ReactNode;
}) {
  return (
    <header className="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
      <div className="min-w-0">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          {title}
        </h1>
        {description && (
          <p className="mt-2 max-w-[70ch] text-fc-body text-fc-muted">{description}</p>
        )}
      </div>
      {actions && <div className="flex flex-wrap items-center gap-3">{actions}</div>}
    </header>
  );
}
