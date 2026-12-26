import type { ReactNode } from "react";
import Form from "next/form";
import Link from "next/link";
import { SearchIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { cn } from "@/lib/utils";

/**
 * Bilah filter halaman aplikasi (skill design-system §5 "Bilah filter").
 * Semua state di URL: tiap pilihan adalah tautan jadi, sehingga hasil
 * saringan bisa dikirim ke staf lain dan komponen ini tidak perlu state.
 */
export type FilterOption = { value: string; label: string; href: string };

/** Alamat dengan filter yang terisi saja. Tanpa `page`: ganti filter kembali ke halaman 1. */
export function filterHref(path: string, params: Record<string, string | undefined>): string {
  const query = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value) query.set(key, value);
  }
  return query.size ? `${path}?${query}` : path;
}

export function FilterBar({ children }: { children: ReactNode }) {
  return <div className="flex flex-wrap items-center gap-2.5">{children}</div>;
}

/** Satu segmen. Dipakai juga `LayoutPicker`, yang menyimpan alih-alih menyaring. */
export function segmentClass(active: boolean): string {
  return cn(
    "inline-flex min-h-11 items-center justify-center rounded-pill px-5 text-fc-body-sm font-medium whitespace-nowrap transition-colors",
    active ? "bg-fc-bg-hero text-fc-primary" : "text-fc-ink-soft hover:text-fc-primary"
  );
}

/**
 * Kontrol bersegmen untuk dimensi utama dengan 2 sampai 4 pilihan. Segmen
 * aktif memakai tint, bukan `primary` solid: "Semua" bukan aksi dan tidak
 * boleh jadi yang paling menonjol di halaman.
 */
export function FilterSegments({
  label,
  value,
  options,
}: {
  label: string;
  value: string;
  options: FilterOption[];
}) {
  const oneRow = options.length <= 3;
  return (
    <nav
      aria-label={label}
      className={cn(
        "grid w-full border border-fc-line bg-fc-surface p-[3px] sm:flex sm:w-auto sm:rounded-pill",
        options.length === 3 ? "grid-cols-3" : "grid-cols-2",
        oneRow ? "rounded-pill" : "rounded-panel"
      )}
    >
      {options.map((option) => {
        const active = option.value === value;
        return (
          <Link
            key={option.value}
            href={option.href}
            scroll={false}
            aria-current={active ? "true" : undefined}
            className={segmentClass(active)}
          >
            {option.label}
          </Link>
        );
      })}
    </nav>
  );
}

/** Pencarian. `hidden` membawa filter lain supaya tidak lepas saat mencari. */
export function FilterSearch({
  action,
  query,
  hidden = {},
  label,
  placeholder,
}: {
  action: string;
  query: string;
  hidden?: Record<string, string | undefined>;
  label: string;
  placeholder: string;
}) {
  return (
    // `key`: isian tak terkendali harus ikut kosong saat filternya dihapus.
    <Form
      key={query}
      action={action}
      role="search"
      scroll={false}
      className="flex w-full min-w-0 gap-2.5 sm:w-auto sm:flex-1 sm:basis-[22rem]"
    >
      {Object.entries(hidden).map(([name, value]) =>
        value ? <input key={name} type="hidden" name={name} value={value} /> : null
      )}
      <div className="relative min-w-0 flex-1">
        <SearchIcon
          aria-hidden
          className="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-fc-muted"
        />
        <Input
          type="search"
          name="q"
          defaultValue={query}
          placeholder={placeholder}
          aria-label={label}
          className="h-11 pl-10"
        />
      </div>
      <Button type="submit" variant="outline">
        Cari
      </Button>
    </Form>
  );
}

/** Dirender pemanggil hanya saat ada yang bisa dihapus. */
export function FilterClear({ href, children = "Hapus filter" }: { href: string; children?: ReactNode }) {
  return (
    <Link
      href={href}
      scroll={false}
      className="inline-flex min-h-11 items-center rounded-pill px-3 text-fc-body-sm font-medium text-fc-primary underline-offset-4 hover:underline"
    >
      {children}
    </Link>
  );
}
