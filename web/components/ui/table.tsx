import * as React from "react";
import { cn } from "@/lib/cn";

/**
 * Table Flocity — shadcn sebagai titik awal, disesuaikan ke token kita
 * (skill design-system §3 §5): pembungkus radius `card` (22px) + bayangan
 * biru-dingin `shadow-fc-card`, bukan ring abu default shadcn. Baris
 * dipisah `border-fc-line`, bukan hitam.
 *
 * `className` dipasang ke PEMBUNGKUS (kartu), bukan ke `<table>`. Pemanggil
 * hampir selalu memberi jarak (`mt-8`); di `<table>` margin itu jatuh di
 * DALAM kartu, jadi kartu menempel ke teks di atasnya dan kepala tabel
 * terdorong turun oleh pita putih kosong. Kelas untuk elemen tabelnya
 * sendiri lewat `tableClassName`.
 */
function Table({
  className,
  tableClassName,
  ...props
}: React.ComponentProps<"table"> & { tableClassName?: string }) {
  return (
    <div
      data-slot="table-container"
      className={cn(
        "relative w-full overflow-x-auto rounded-card bg-fc-surface shadow-fc-card",
        className
      )}
    >
      <table
        data-slot="table"
        className={cn("w-full caption-bottom text-fc-body-sm", tableClassName)}
        {...props}
      />
    </div>
  );
}

function TableHeader({ className, ...props }: React.ComponentProps<"thead">) {
  return (
    <thead
      data-slot="table-header"
      className={cn("border-b border-fc-line [&_tr]:border-b-0", className)}
      {...props}
    />
  );
}

function TableBody({ className, ...props }: React.ComponentProps<"tbody">) {
  return (
    <tbody
      data-slot="table-body"
      className={cn("[&_tr:last-child]:border-0", className)}
      {...props}
    />
  );
}

function TableRow({ className, ...props }: React.ComponentProps<"tr">) {
  return (
    <tr
      data-slot="table-row"
      className={cn(
        "border-b border-fc-line transition-colors hover:bg-fc-bg-hero/40",
        className
      )}
      {...props}
    />
  );
}

function TableHead({ className, ...props }: React.ComponentProps<"th">) {
  return (
    <th
      data-slot="table-head"
      className={cn(
        "h-11 px-4 text-left align-middle text-fc-body-sm font-semibold text-fc-ink-soft whitespace-nowrap",
        className
      )}
      {...props}
    />
  );
}

function TableCell({ className, ...props }: React.ComponentProps<"td">) {
  return (
    <td
      data-slot="table-cell"
      className={cn("px-4 py-3 align-middle text-fc-ink", className)}
      {...props}
    />
  );
}

function TableCaption({ className, ...props }: React.ComponentProps<"caption">) {
  return (
    <caption
      data-slot="table-caption"
      className={cn("mt-4 text-fc-body-sm text-fc-muted", className)}
      {...props}
    />
  );
}

export { Table, TableHeader, TableBody, TableRow, TableHead, TableCell, TableCaption };
