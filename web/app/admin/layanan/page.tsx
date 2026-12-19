import type { Metadata } from "next";
import Link from "next/link";
import { PlusIcon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { Pagination } from "@/components/ui/pagination";
import { AccessDenied } from "@/components/admin/access-denied";
import { PublicServiceFilters } from "@/components/admin/public-service-filters";
import { listAdminPublicServices, listAdminPublicServiceCategories } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { AdminCollection, AdminPublicService } from "@/lib/api/admin-types";
import type { PublicServiceCategory } from "@/lib/api/types";

/**
 * `instant = false`: halaman di balik login, seluruh isinya tergantung
 * siapa yang masuk dan izin apa yang ia punya (CLAUDE.md, pola sama
 * dengan `/admin/entitas` dan `/admin/verifikasi`) — shell kosong yang
 * di-prerender tidak berguna di sini, berbeda dari `/layanan` publik.
 */
export const instant = false;

export const metadata: Metadata = { title: "Layanan Publik" };

async function loadServices(
  published: string | undefined,
  category: string | undefined,
  page: number
): Promise<AdminCollection<AdminPublicService> | "forbidden"> {
  try {
    return await listAdminPublicServices({
      published: published === "1" ? true : published === "0" ? false : undefined,
      category,
      page,
    });
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

async function loadCategories(): Promise<PublicServiceCategory[]> {
  try {
    return await listAdminPublicServiceCategories();
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return [];
    throw error;
  }
}

function verificationCell(service: AdminPublicService) {
  if (!service.last_verified_at) {
    return <Badge variant="outline">Belum diverifikasi</Badge>;
  }
  return (
    <span className="text-fc-body-sm text-fc-muted">
      {new Date(service.last_verified_at).toLocaleDateString("id-ID", {
        day: "numeric",
        month: "short",
        year: "numeric",
      })}
    </span>
  );
}

/**
 * Daftar layanan publik — termasuk draft (docs/phase3-progress.md
 * Tahap 5 poin 1). Urutan baris persis dari API:
 * `last_verified_at ASC NULLS FIRST` — "perlu verifikasi ulang" paling
 * atas, TIDAK diurutkan ulang di sini (§0.10, "mengubah urutan baris,
 * bukan gerbang publikasi"). Fetch dipisah dari JSX (eslint
 * `react-hooks/error-boundaries`).
 */
export default async function AdminPublicServicesPage(
  props: PageProps<"/admin/layanan">
) {
  const searchParams = await props.searchParams;
  const page = typeof searchParams.page === "string" ? Number(searchParams.page) : 1;
  const published = typeof searchParams.published === "string" ? searchParams.published : undefined;
  const category = typeof searchParams.category === "string" ? searchParams.category : undefined;

  const [result, categories] = await Promise.all([
    loadServices(published, category, page),
    loadCategories(),
  ]);

  if (result === "forbidden") {
    return (
      <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          Layanan Publik
        </h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak mengelola layanan publik." />
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
            Layanan Publik
          </h1>
          <p className="mt-2 text-fc-body text-fc-muted">
            Disusun urut layanan yang paling lama belum diverifikasi. Ini bukan jadwal otomatis,
            hanya urutan baca. Tanggal tua tetap tampil ke publik apa adanya.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2.5">
          <Button variant="outline" render={<Link href="/admin/layanan/kategori" />}>
            Kelola Kategori
          </Button>
          <Button variant="accent" render={<Link href="/admin/layanan/baru" />}>
            <PlusIcon />
            Tambah Layanan
          </Button>
        </div>
      </div>

      <div className="mt-6">
        <PublicServiceFilters categories={categories} />
      </div>

      {result.data.length === 0 ? (
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">
            {published || category
              ? "Tidak ada layanan yang cocok dengan filter ini."
              : "Belum ada layanan publik. Tambah layanan pertama."}
          </p>
        </div>
      ) : (
        <div className="mt-8 flex flex-col gap-4">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Nama</TableHead>
                <TableHead>Kategori</TableHead>
                <TableHead>Status</TableHead>
                <TableHead>Terakhir diverifikasi</TableHead>
                <TableHead className="text-right">Aksi</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {result.data.map((service) => (
                <TableRow key={service.ulid}>
                  <TableCell>
                    <p className="font-medium text-fc-ink">{service.name}</p>
                    <p className="text-fc-body-sm text-fc-muted">{service.phone}</p>
                  </TableCell>
                  <TableCell className="text-fc-body-sm text-fc-muted">
                    <div className="flex items-center gap-1.5">
                      {service.category?.name ?? "-"}
                      {service.category &&
                        categories.find((c) => c.slug === service.category?.slug)?.is_emergency && (
                          <Badge variant="outline">Darurat</Badge>
                        )}
                    </div>
                  </TableCell>
                  <TableCell>
                    <Badge variant={service.is_published ? "ok" : "outline"}>
                      {service.is_published ? "Terbit" : "Draft"}
                    </Badge>
                  </TableCell>
                  <TableCell>{verificationCell(service)}</TableCell>
                  <TableCell className="text-right">
                    <Button
                      variant="outline"
                      size="sm"
                      className="min-h-11"
                      render={<Link href={`/admin/layanan/${service.ulid}`} />}
                    >
                      Ubah
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>

          <Pagination
            currentPage={result.meta.current_page}
            lastPage={result.meta.last_page}
            buildHref={(targetPage) => {
              const params = new URLSearchParams();
              params.set("page", String(targetPage));
              if (published) params.set("published", published);
              if (category) params.set("category", category);
              return `/admin/layanan?${params}`;
            }}
          />
        </div>
      )}

      <p className="mt-6 text-fc-body-sm text-fc-muted">
        Total <span className="tabular-nums">{result.meta.total}</span> layanan.
      </p>
    </div>
  );
}
