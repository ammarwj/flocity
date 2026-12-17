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
import { listAdvertisements } from "@/lib/api/admin-ads";
import { ApiError } from "@/lib/api/client";
import { adState, formatWib, PLACEMENT_LABEL, PLACEMENT_OPTIONS } from "@/lib/ads-format";
import { cn } from "@/lib/utils";
import type { AdminAdvertisement, AdminCollection } from "@/lib/api/admin-types";

/** Halaman di balik login: isinya tergantung siapa yang masuk (lihat `/admin/layanan`). */
export const instant = false;

export const metadata: Metadata = { title: "Iklan" };

const STATUS_FILTERS = [
  { value: "", label: "Semua status" },
  { value: "draft", label: "Draft" },
  { value: "active", label: "Disetujui tayang" },
  { value: "paused", label: "Dijeda" },
] as const;

async function loadAds(
  status: string | undefined,
  placement: string | undefined,
  page: number
): Promise<AdminCollection<AdminAdvertisement> | "forbidden"> {
  try {
    return await listAdvertisements({ status, placement, page });
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

function filterHref(status: string | undefined, placement: string | undefined): string {
  const params = new URLSearchParams();
  if (status) params.set("status", status);
  if (placement) params.set("placement", placement);
  const s = params.toString();
  return `/admin/iklan${s ? `?${s}` : ""}`;
}

function FilterLink({ href, active, children }: { href: string; active: boolean; children: React.ReactNode }) {
  return (
    <Link
      href={href}
      aria-current={active ? "true" : undefined}
      className={cn(
        "inline-flex min-h-11 items-center rounded-pill border px-4 text-fc-body-sm font-medium transition-colors",
        active
          ? "border-fc-primary bg-fc-primary text-white"
          : "border-fc-line bg-fc-surface text-fc-ink-soft hover:text-fc-primary"
      )}
    >
      {children}
    </Link>
  );
}

export default async function AdminAdvertisementsPage(props: PageProps<"/admin/iklan">) {
  const searchParams = await props.searchParams;
  const page = typeof searchParams.page === "string" ? Number(searchParams.page) : 1;
  const status = typeof searchParams.status === "string" ? searchParams.status : undefined;
  const placement = typeof searchParams.placement === "string" ? searchParams.placement : undefined;

  const result = await loadAds(status, placement, page);

  if (result === "forbidden") {
    return (
      <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">Iklan</h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak mengelola iklan." />
        </div>
      </div>
    );
  }

  const filtered = Boolean(status || placement);

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">Iklan</h1>
          <p className="mt-2 max-w-[640px] text-fc-body text-fc-muted">
            Iklan dikelola manual: tidak ada tagihan di sistem ini. Setiap iklan tampil dengan label
            di halaman publik, di slot terpisah dari hasil pencarian.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2.5">
          <Button variant="outline" render={<Link href="/admin/iklan/pengiklan" />}>
            Kelola Pengiklan
          </Button>
          <Button variant="accent" render={<Link href="/admin/iklan/baru" />}>
            <PlusIcon />
            Tambah Iklan
          </Button>
        </div>
      </div>

      <div className="mt-6 flex flex-col gap-1">
        <div className="flex flex-wrap gap-2" role="group" aria-label="Filter status">
          {STATUS_FILTERS.map((item) => (
            <FilterLink key={item.value} href={filterHref(item.value || undefined, placement)} active={(status ?? "") === item.value}>
              {item.label}
            </FilterLink>
          ))}
        </div>
        <div className="flex flex-wrap gap-2" role="group" aria-label="Filter tempat tayang">
          <FilterLink href={filterHref(status, undefined)} active={!placement}>
            Semua tempat
          </FilterLink>
          {PLACEMENT_OPTIONS.map((item) => (
            <FilterLink key={item.value} href={filterHref(status, item.value)} active={placement === item.value}>
              {item.label}
            </FilterLink>
          ))}
        </div>
      </div>

      {result.data.length === 0 ? (
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">
            {filtered
              ? "Tidak ada iklan yang cocok dengan filter ini."
              : "Belum ada iklan. Tambah pengiklan, lalu tambah iklan pertama."}
          </p>
        </div>
      ) : (
        <div className="mt-8 flex flex-col gap-4">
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
                      <p className="text-fc-body-sm text-fc-muted">{ad.advertiser?.name}</p>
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
        Total <span className="tabular-nums">{result.meta.total}</span> iklan.
      </p>
    </div>
  );
}
