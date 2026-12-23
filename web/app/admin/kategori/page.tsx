import type { Metadata } from "next";
import { Badge } from "@/components/ui/badge";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { AccessDenied } from "@/components/admin/access-denied";
import { CategoryFormDialog } from "@/components/admin/category-form-dialog";
import { listAdminCategories } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { AdminCategory, AdminCollection } from "@/lib/api/admin-types";
import { findIcon } from "@/lib/icons";
import { textColorForTint, tintOrDefault } from "@/lib/tint-contrast";

/**
 * `instant = false`: halaman ini membaca data per-permintaan di balik
 * login (cookie sesi → `Authorization: Bearer`), jadi tidak ada yang bisa
 * di-prerender saat build. Next.js 16 `cacheComponents` menuntut akses
 * dinamis dibungkus `<Suspense>` ATAU route-nya dinyatakan blocking —
 * untuk dashboard admin yang kedua yang benar: shell kosong yang
 * di-prerender tidak berguna bagi halaman yang seluruh isinya tergantung
 * siapa yang login dan izin apa yang ia punya.
 *
 * Bedanya dengan halaman publik: di sana shell PPR memang berharga
 * (SEO + muat cepat bagi anonim), jadi `app/direktori` memakai
 * `<Suspense>`, bukan ini.
 */
export const instant = false;

export const metadata: Metadata = { title: "Kategori" };

async function loadCategories(): Promise<AdminCollection<AdminCategory> | "forbidden"> {
  try {
    return await listAdminCategories();
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

/**
 * CRUD kategori. Tidak ada aksi hapus — API tidak menyediakan DELETE
 * untuk kategori (hanya GET/POST/PUT, lihat `api/routes/api.php`); UI
 * tidak menambahkan tombol yang tidak punya endpoint di belakangnya.
 * Menonaktifkan (`is_active = false`) adalah jalan yang disediakan.
 * Fetch dipisah dari JSX (eslint `react-hooks/error-boundaries`).
 */
export default async function AdminCategoriesPage() {
  const result = await loadCategories();

  if (result === "forbidden") {
    return (
      <div className="fc-page">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          Kategori
        </h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak mengelola kategori." />
        </div>
      </div>
    );
  }

  return (
    <div className="fc-page">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
            Kategori
          </h1>
          <p className="mt-2 text-fc-body text-fc-muted">
            Kategori dipakai direktori publik, filter pencarian, dan registrasi entitas.
          </p>
        </div>
        <CategoryFormDialog mode="create" categories={result.data} />
      </div>

      {result.data.length === 0 ? (
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">
            Belum ada kategori. Tambah kategori pertama.
          </p>
        </div>
      ) : (
        <Table className="mt-8">
          <TableHeader>
            <TableRow>
              <TableHead>Nama</TableHead>
              <TableHead>Induk</TableHead>
              <TableHead>Urutan</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Aksi</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {result.data.map((category) => (
              <TableRow key={category.slug}>
                <TableCell>
                  <div className="flex items-center gap-2">
                    <CategorySwatch tint={category.tint} icon={category.icon} />
                    <div>
                      <p className="font-medium text-fc-ink">{category.name}</p>
                      <p className="text-fc-body-sm text-fc-muted">{category.slug}</p>
                    </div>
                  </div>
                </TableCell>
                <TableCell className="text-fc-body-sm text-fc-muted">
                  {category.parent ?? "-"}
                </TableCell>
                <TableCell className="tabular-nums text-fc-body-sm text-fc-muted">
                  {category.sort_order}
                </TableCell>
                <TableCell>
                  <Badge variant={category.is_active ? "ok" : "outline"}>
                    {category.is_active ? "Aktif" : "Nonaktif"}
                  </Badge>
                </TableCell>
                <TableCell className="text-right">
                  <CategoryFormDialog mode="edit" category={category} categories={result.data} />
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      )}
    </div>
  );
}

/**
 * Pratinjau tile beranda: tint + ikon kategori, dengan warna ikon dihitung
 * dari kecerahan tint (sama dengan `CategoryGrid`), bukan dari slug.
 */
function CategorySwatch({ tint, icon }: { tint: string | null; icon: string | null }) {
  const Icon = findIcon(icon);
  return (
    <span
      aria-hidden="true"
      className="grid size-9 shrink-0 place-items-center rounded-dot"
      style={{ backgroundColor: tintOrDefault(tint), color: textColorForTint(tint) }}
    >
      {/* eslint-disable-next-line react-hooks/static-components -- lihat `lib/icons.ts`: mencari komponen lucide yang sudah ada, bukan membuat komponen baru */}
      {Icon && <Icon className="size-4.5" strokeWidth={1.75} />}
    </span>
  );
}
