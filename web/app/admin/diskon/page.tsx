import type { Metadata } from "next";
import Link from "next/link";
import { AccessDenied } from "@/components/admin/access-denied";
import { DiscountCodeFormDialog } from "@/components/admin/discount-code-form-dialog";
import { PageHeader } from "@/components/shell/page-header";
import { Badge } from "@/components/ui/badge";
import { Pagination } from "@/components/ui/pagination";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { listAdminDiscountCodes } from "@/lib/api/admin";
import type { AdminCollection, AdminDiscountCode } from "@/lib/api/admin-types";
import { ApiError } from "@/lib/api/client";
import { getPublicPlans } from "@/lib/api/plans";
import { formatWib } from "@/lib/ads-format";
import { DISCOUNT_STATE_LABEL, discountScopeLabel, discountValueLabel } from "@/lib/discount-format";

/** Di balik login, tidak ada yang bisa di-prerender (lihat `app/admin/audit-log/page.tsx`). */
export const instant = false;

export const metadata: Metadata = { title: "Kode diskon" };

async function loadCodes(page: number): Promise<AdminCollection<AdminDiscountCode> | "forbidden"> {
  try {
    return await listAdminDiscountCodes({ page });
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

/**
 * Kode diskon checkout paket (keputusan user 2026-12-23). Gate
 * `discount_codes.manage` diputuskan API; izin itu tidak ada di lantai role
 * `admin`, jadi pesan penolakan menyebut siapa yang bisa memberikannya.
 * Keadaan tiap kode (`state`) dan jumlah pemakaian datang dari server.
 */
export default async function AdminDiscountCodesPage(props: PageProps<"/admin/diskon">) {
  const searchParams = await props.searchParams;
  const page = Number(typeof searchParams.page === "string" ? searchParams.page : 1) || 1;

  const [result, publicPlans] = await Promise.all([loadCodes(page), getPublicPlans()]);
  const plans = publicPlans
    .filter((plan) => plan.price_monthly > 0 || (plan.price_yearly ?? 0) > 0)
    .map((plan) => ({ id: plan.id, name: plan.name }));

  if (result === "forbidden") {
    return (
      <div className="fc-page">
        <PageHeader title="Kode diskon" description="Potongan harga yang bisa dipakai pemilik entitas saat membeli paket." />
        <div className="mt-7">
          <AccessDenied message="Anda belum diberi izin mengelola kode diskon. Minta super admin memberikan izin “Membuat dan mengubah kode diskon” ke akun Anda." />
        </div>
      </div>
    );
  }

  return (
    <div className="fc-page">
      <PageHeader
        title="Kode diskon"
        description="Potongan harga yang bisa dipakai pemilik entitas saat membeli paket. Satu entitas memakai satu kode sekali."
        actions={<DiscountCodeFormDialog mode="create" plans={plans} />}
      />

      {result.data.length === 0 ? (
        <div className="mt-7 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">
            Belum ada kode diskon. Kode yang dibuat di sini bisa diketik pemilik entitas di halaman checkout.
          </p>
        </div>
      ) : (
        <div className="mt-7 flex flex-col gap-4">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Kode</TableHead>
                <TableHead className="text-right">Potongan</TableHead>
                <TableHead>Berlaku untuk</TableHead>
                <TableHead className="text-right">Terpakai</TableHead>
                <TableHead>Masa berlaku</TableHead>
                <TableHead>
                  <span className="sr-only">Aksi</span>
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {result.data.map((code) => (
                <TableRow key={code.id}>
                  <TableCell>
                    <Link
                      href={`/admin/diskon/${code.id}`}
                      className="inline-flex min-h-11 items-center font-semibold whitespace-nowrap text-fc-primary hover:underline"
                    >
                      {code.code}
                    </Link>
                    <span className="block">
                      <Badge variant={code.state === "active" ? "ok" : "outline"}>{DISCOUNT_STATE_LABEL[code.state]}</Badge>
                    </span>
                  </TableCell>
                  <TableCell className="text-right font-medium tabular-nums whitespace-nowrap text-fc-ink">
                    {discountValueLabel(code.type, code.value)}
                  </TableCell>
                  <TableCell className="text-fc-body-sm text-fc-ink-soft">{discountScopeLabel(code)}</TableCell>
                  <TableCell className="text-right text-fc-body-sm tabular-nums whitespace-nowrap text-fc-ink">
                    {code.redeemed_count}
                    {code.max_redemptions !== null && <span className="text-fc-muted"> dari {code.max_redemptions}</span>}
                    {code.held_count > 0 && (
                      <span className="block text-fc-tag font-normal text-fc-muted">{code.held_count} menunggu bayar</span>
                    )}
                  </TableCell>
                  <TableCell className="text-fc-body-sm whitespace-nowrap text-fc-ink-soft">
                    {code.starts_at || code.ends_at ? (
                      <>
                        {code.starts_at && <span className="block">Mulai {formatWib(code.starts_at)}</span>}
                        {code.ends_at && <span className="block">Sampai {formatWib(code.ends_at)}</span>}
                      </>
                    ) : (
                      "Tanpa batas waktu"
                    )}
                  </TableCell>
                  <TableCell className="text-right">
                    <DiscountCodeFormDialog mode="edit" code={code} plans={plans} />
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>

          <Pagination
            currentPage={result.meta.current_page}
            lastPage={result.meta.last_page}
            buildHref={(targetPage) => `/admin/diskon?page=${targetPage}`}
          />
        </div>
      )}
    </div>
  );
}
