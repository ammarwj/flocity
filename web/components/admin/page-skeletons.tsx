import type { ReactNode } from "react";
import { PageHeader } from "@/components/shell/page-header";
import { Bar, Card, Fields, Heading, Pulse, Rows } from "@/components/shell/skeleton";
import { cn } from "@/lib/cn";

/**
 * Kerangka muat halaman admin, dipasang lewat `loading.tsx` tiap rute.
 *
 * Hanya judul bagian yang ditulis sungguhan. Penjelasan dan tombol aksi
 * tetap berupa bidang: keduanya bergantung pada data dan izin, dan tombol
 * yang tampil lalu hilang karena 403 lebih buruk daripada belum tampil.
 */
function AdminSkeleton({
  title,
  action = false,
  children,
}: {
  /** Kosong = judul aslinya berasal dari data (nomor tagihan, nama layanan). */
  title?: string;
  action?: boolean;
  children: ReactNode;
}) {
  return (
    <div className="fc-page">
      {title ? (
        <PageHeader
          title={title}
          description={<Line className="w-96" />}
          actions={action && <Line className="h-11 w-40" />}
        />
      ) : (
        <div aria-hidden className="animate-pulse">
          <div className="flex h-11 items-center">
            <Bar className="h-8 w-72 max-w-full bg-fc-line" />
          </div>
          <Bar className="mt-3 w-56 max-w-full bg-fc-line" />
        </div>
      )}
      {children}
    </div>
  );
}

/** `span`, bukan `Bar`: penjelasan `PageHeader` dirender di dalam `<p>`. */
function Line({ className }: { className?: string }) {
  return (
    <span aria-hidden className="flex min-h-6 animate-pulse items-center">
      <span className={cn("block h-3 max-w-full rounded-pill bg-fc-line", className)} />
    </span>
  );
}

function TableRows({ columns, className }: { columns: number; className?: string }) {
  return (
    <div className={cn("overflow-hidden rounded-card bg-fc-surface shadow-fc-card", className)}>
      {Array.from({ length: 9 }, (_, row) => (
        <div
          key={row}
          className={cn(
            "flex items-center gap-6 border-b border-fc-line px-4 last:border-b-0",
            row === 0 ? "h-11" : "h-17"
          )}
        >
          {Array.from({ length: columns }, (_, column) => (
            <div key={column} className={cn("flex-1", column > 2 && "max-md:hidden")}>
              <Bar className={cn("w-3/4", (row === 0 || column === 0) && "bg-fc-line")} />
              {row > 0 && column === 0 && <Bar className="mt-2 w-1/2" />}
            </div>
          ))}
        </div>
      ))}
    </div>
  );
}

export function AdminTableSkeleton({
  title,
  action,
  filters = 0,
  columns = 5,
}: {
  title?: string;
  action?: boolean;
  /** Jumlah kontrol di bilah filter; 0 = halaman tanpa filter. */
  filters?: number;
  columns?: number;
}) {
  return (
    <AdminSkeleton title={title} action={action}>
      <Pulse>
        {filters > 0 && (
          <div className="mb-5 flex flex-wrap gap-3">
            {Array.from({ length: filters }, (_, i) => (
              <Bar key={i} className="h-11 w-48 bg-fc-line max-sm:w-full" />
            ))}
          </div>
        )}
        <TableRows columns={columns} />
      </Pulse>
    </AdminSkeleton>
  );
}

export function AdminListSkeleton({ title, action }: { title: string; action?: boolean }) {
  return (
    <AdminSkeleton title={title} action={action}>
      <Pulse className="rounded-card bg-fc-surface px-7 pb-2 shadow-fc-card max-[900px]:px-5">
        <Rows count={6} />
      </Pulse>
    </AdminSkeleton>
  );
}

/** Tiga kolom kelompok tautan (`/admin/tautan-footer`). */
export function AdminColumnsSkeleton({ title, action }: { title: string; action?: boolean }) {
  return (
    <AdminSkeleton title={title} action={action}>
      <Pulse className="grid gap-6 xl:grid-cols-3">
        {[0, 1, 2].map((column) => (
          <Card key={column}>
            <Heading />
            <Rows count={3} />
          </Card>
        ))}
      </Pulse>
    </AdminSkeleton>
  );
}

export function AdminFormSkeleton({ title, narrow = false }: { title?: string; narrow?: boolean }) {
  return (
    <AdminSkeleton title={title}>
      <Pulse className={narrow ? "max-w-[760px]" : undefined}>
        <Card>
          <Heading />
          <Fields count={narrow ? 1 : 6} className={cn("mt-6", !narrow && "md:grid-cols-2")} />
          <Bar className="mt-6 h-11 w-36 bg-fc-line" />
        </Card>
      </Pulse>
    </AdminSkeleton>
  );
}

/** Rincian satu baris: kartu bertumpuk, dengan kolom samping bila `aside`. */
export function AdminDetailSkeleton({ aside = false }: { aside?: boolean }) {
  return (
    <AdminSkeleton>
      <Pulse className={cn("grid items-start gap-6", aside && "xl:grid-cols-[minmax(0,1fr)_420px]")}>
        <Card>
          <Heading />
          <Rows count={3} />
        </Card>
        <Card>
          <Heading />
          <div className="mt-6 flex flex-col gap-4">
            <Bar />
            <Bar className="w-4/5" />
            <Bar className="w-3/5" />
          </div>
        </Card>
      </Pulse>
    </AdminSkeleton>
  );
}
