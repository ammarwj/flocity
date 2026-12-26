import type { Metadata } from "next";
import Link from "next/link";
import { PlusIcon } from "lucide-react";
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
import { AdvertisementFilters } from "@/components/admin/advertisement-filters";
import { listAdvertisements } from "@/lib/api/admin-ads";
import { ApiError } from "@/lib/api/client";
import { adState, formatWib, PLACEMENT_LABEL } from "@/lib/ads-format";
import type { AdminAdvertisementList } from "@/lib/api/admin-types";
import { PageHeader } from "@/components/shell/page-header";

/** Halaman di balik login: isinya tergantung siapa yang masuk (lihat `/admin/layanan`). */
export const instant = false;

export const metadata: Metadata = { title: "Iklan" };

async function loadAds(
  status: string | undefined,
  placement: string | undefined,
  page: number
): Promise<AdminAdvertisementList | "forbidden"> {
  try {
    return await listAdvertisements({ status, placement, page });
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

export default async function AdminAdvertisementsPage(props: PageProps<"/admin/iklan">) {
  const searchParams = await props.searchParams;
  const page = typeof searchParams.page === "string" ? Number(searchParams.page) : 1;
  const status = typeof searchParams.status === "string" ? searchParams.status : undefined;
  const placement = typeof searchParams.placement === "string" ? searchParams.placement : undefined;

  const result = await loadAds(status, placement, page);

  if (result === "forbidden") {
    return (
      <div className="fc-page">
        <PageHeader title="Iklan" />
        <div className="mt-7">
          <AccessDenied message="Anda tidak berhak mengelola iklan." />
        </div>
      </div>
    );
  }

  const filtered = Boolean(status || placement);

  return (
    <div className="fc-page">
      <PageHeader
        title="Iklan"
        description="Iklan yang Anda tambahkan dan banner dari pemilik entitas. Banner pemilik baru tayang setelah disetujui."
        actions={
          <>
            <Button variant="outline" render={<Link href="/admin/iklan/pengiklan" />}>
              Kelola pengiklan
            </Button>
            <Button variant="accent" render={<Link href="/admin/iklan/baru" />}>
              <PlusIcon />
              Tambah iklan
            </Button>
          </>
        }
      />

      {result.meta.awaiting_review > 0 && status !== "review" && (
        <div className="mt-7 flex flex-wrap items-center gap-3 rounded-float bg-fc-sponsor-bg px-4 py-3">
          <p className="flex-1 basis-60 text-fc-body-sm text-fc-sponsor-ink">
            <span className="tabular-nums">{result.meta.awaiting_review}</span> banner dari pemilik entitas menunggu
            persetujuan.
          </p>
          <Button variant="outline" render={<Link href="/admin/iklan?status=review" />}>
            Periksa
          </Button>
        </div>
      )}

      <div className="mt-7">
        <AdvertisementFilters status={status ?? ""} placement={placement ?? ""} />
      </div>

      {result.data.length === 0 ? (
        <div className="mt-5 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">
            {filtered
              ? "Tidak ada iklan yang cocok dengan filter ini."
              : "Belum ada iklan. Tambah pengiklan, lalu tambah iklan pertama."}
          </p>
        </div>
      ) : (
        <div className="mt-5 flex flex-col gap-4">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Iklan</TableHead>
                <TableHead>Tempat tayang</TableHead>
                <TableHead>Status</TableHead>
                <TableHead>Jadwal</TableHead>
                <TableHead className="text-right">Aksi</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {result.data.map((ad) => {
                const state = adState(ad);
                return (
                  <TableRow key={ad.ulid}>
                    <TableCell>
                      <p className="font-medium text-fc-ink">{ad.title}</p>
                      <p className="text-fc-body-sm text-fc-muted">
                        {ad.owner_entity ? `Dari pemilik ${ad.owner_entity.name}` : ad.advertiser?.name}
                      </p>
                    </TableCell>
                    <TableCell className="text-fc-body-sm text-fc-muted">{PLACEMENT_LABEL[ad.placement]}</TableCell>
                    <TableCell>
                      <Badge variant={state.tone}>{state.label}</Badge>
                    </TableCell>
                    <TableCell className="text-fc-body-sm text-fc-muted">
                      <p>{formatWib(ad.starts_at)}</p>
                      <p>{formatWib(ad.ends_at)}</p>
                    </TableCell>
                    <TableCell className="text-right">
                      <Button variant="outline" size="sm" className="min-h-11" render={<Link href={`/admin/iklan/${ad.ulid}`} />}>
                        Buka
                      </Button>
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>

          <Pagination
            currentPage={result.meta.current_page}
            lastPage={result.meta.last_page}
            buildHref={(targetPage) => {
              const params = new URLSearchParams();
              params.set("page", String(targetPage));
              if (status) params.set("status", status);
              if (placement) params.set("placement", placement);
              return `/admin/iklan?${params}`;
            }}
          />
        </div>
      )}

      <p className="mt-6 text-fc-body-sm text-fc-muted">
        Total <span className="tabular-nums">{result.meta.total}</span> iklan
      </p>
    </div>
  );
}
