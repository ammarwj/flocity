import type { Metadata } from "next";
import Link from "next/link";
import { ArrowLeftIcon } from "lucide-react";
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
import { PublicServiceCategoryFormDialog } from "@/components/admin/public-service-category-form-dialog";
import { DeletePublicServiceCategoryButton } from "@/components/admin/delete-public-service-category-button";
import { listAdminPublicServiceCategories } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { PublicServiceCategory } from "@/lib/api/types";

export const instant = false;

export const metadata: Metadata = { title: "Kategori Layanan Publik" };

async function loadCategories(): Promise<PublicServiceCategory[] | "forbidden"> {
  try {
    return await listAdminPublicServiceCategories();
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

/**
 * CRUD kategori layanan publik, termasuk penanda `is_emergency`
 * (docs/phase3-progress.md Tahap 5 poin 4, §0.8). Gate-nya
 * `public_services.manage` — SAMA dengan gate CRUD layanan, bukan
 * permission baru (`Admin\PublicServiceCategoryController::authorizeManage()`).
 */
export default async function AdminPublicServiceCategoriesPage() {
  const result = await loadCategories();

  if (result === "forbidden") {
    return (
      <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          Kategori Layanan Publik
        </h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak mengelola kategori layanan publik." />
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <Link
        href="/admin/layanan"
        className="inline-flex min-h-11 items-center gap-1.5 text-fc-body-sm font-medium text-fc-ink-soft hover:text-fc-primary"
      >
        <ArrowLeftIcon className="size-4" />
        Layanan Publik
      </Link>

      <div className="mt-4 flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
            Kategori Layanan Publik
          </h1>
          <p className="mt-2 text-fc-body text-fc-muted">
            Kategori darurat ditandai di sini — admin tidak menulisnya di kode mana pun.
          </p>
        </div>
        <PublicServiceCategoryFormDialog mode="create" />
      </div>

      {result.length === 0 ? (
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">
            Belum ada kategori layanan publik. Tambah kategori pertama.
          </p>
        </div>
      ) : (
        <Table className="mt-8">
          <TableHeader>
            <TableRow>
              <TableHead>Nama</TableHead>
              <TableHead>Ikon</TableHead>
              <TableHead>Urutan</TableHead>
              <TableHead>Darurat</TableHead>
              <TableHead className="text-right">Aksi</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {result.map((category) => (
              <TableRow key={category.slug}>
                <TableCell>
                  <p className="font-medium text-fc-ink">{category.name}</p>
                  <p className="text-fc-body-sm text-fc-muted">{category.slug}</p>
                </TableCell>
                <TableCell className="text-fc-body-sm text-fc-muted">
                  {category.icon ?? "—"}
                </TableCell>
                <TableCell className="tabular-nums text-fc-body-sm text-fc-muted">
                  {category.sort_order}
                </TableCell>
                <TableCell>
                  {category.is_emergency ? (
                    <Badge variant="outline">Darurat</Badge>
                  ) : (
                    <span className="text-fc-body-sm text-fc-muted">—</span>
                  )}
                </TableCell>
                <TableCell className="text-right">
                  <div className="flex justify-end gap-1.5">
                    <PublicServiceCategoryFormDialog mode="edit" category={category} />
                    <DeletePublicServiceCategoryButton slug={category.slug} name={category.name} />
                  </div>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      )}
    </div>
  );
}
