import type { Metadata } from "next";
import Link from "next/link";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Pagination } from "@/components/ui/pagination";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { AccessDenied } from "@/components/admin/access-denied";
import { AdvertiserFormDialog, DeleteAdvertiserButton } from "@/components/admin/advertiser-form-dialog";
import { listAdvertisers } from "@/lib/api/admin-ads";
import { ApiError } from "@/lib/api/client";
import type { AdminAdvertiser, AdminCollection } from "@/lib/api/admin-types";

export const instant = false;

export const metadata: Metadata = { title: "Pengiklan" };

async function loadAdvertisers(page: number): Promise<AdminCollection<AdminAdvertiser> | "forbidden"> {
  try {
    return await listAdvertisers({ page });
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

export default async function AdminAdvertisersPage(props: PageProps<"/admin/iklan/pengiklan">) {
  const searchParams = await props.searchParams;
  const page = typeof searchParams.page === "string" ? Number(searchParams.page) : 1;
  const result = await loadAdvertisers(page);

  if (result === "forbidden") {
    return (
      <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">Pengiklan</h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak mengelola pengiklan." />
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">Pengiklan</h1>
          <p className="mt-2 max-w-[640px] text-fc-body text-fc-muted">
            Pihak yang beriklan. Pengiklan yang pernah punya iklan tidak bisa dihapus; nonaktifkan
            saja.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2.5">
          <Button variant="outline" render={<Link href="/admin/iklan" />}>
            Kembali ke Iklan
          </Button>
          <AdvertiserFormDialog mode="create" />
        </div>
      </div>

      {result.data.length === 0 ? (
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">Belum ada pengiklan. Tambah pengiklan pertama.</p>
        </div>
      ) : (
        <div className="mt-8 flex flex-col gap-4">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Nama</TableHead>
                <TableHead>Kontak</TableHead>
                <TableHead>Iklan</TableHead>
                <TableHead>Status</TableHead>
                <TableHead className="text-right">Aksi</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {result.data.map((advertiser) => (
                <TableRow key={advertiser.ulid}>
                  <TableCell className="font-medium text-fc-ink">{advertiser.name}</TableCell>
                  <TableCell className="text-fc-body-sm text-fc-muted">
                    {advertiser.contact?.name ?? "—"}
                    {advertiser.contact?.phone && <p>{advertiser.contact.phone}</p>}
                  </TableCell>
                  <TableCell className="tabular-nums text-fc-body-sm text-fc-muted">
                    {advertiser.advertisements_count ?? 0}
                  </TableCell>
                  <TableCell>
                    <Badge variant={advertiser.is_active ? "ok" : "outline"}>
                      {advertiser.is_active ? "Aktif" : "Nonaktif"}
                    </Badge>
                  </TableCell>
                  <TableCell>
                    <div className="flex justify-end gap-2">
                      <AdvertiserFormDialog mode="edit" advertiser={advertiser} />
                      {(advertiser.advertisements_count ?? 0) === 0 && (
                        <DeleteAdvertiserButton ulid={advertiser.ulid} name={advertiser.name} />
                      )}
                    </div>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>

          <Pagination
            currentPage={result.meta.current_page}
            lastPage={result.meta.last_page}
            buildHref={(targetPage) => `/admin/iklan/pengiklan?page=${targetPage}`}
          />
        </div>
      )}
    </div>
  );
}
