import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { ArrowLeftIcon } from "lucide-react";
import { AccessDenied } from "@/components/admin/access-denied";
import { DiscountCodeFormDialog } from "@/components/admin/discount-code-form-dialog";
import { InvoiceStatusBadge } from "@/components/dashboard/invoice-status-badge";
import { PageHeader } from "@/components/shell/page-header";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { getAdminDiscountCode } from "@/lib/api/admin";
import type { AdminDiscountCodeDetail } from "@/lib/api/admin-types";
import { ApiError } from "@/lib/api/client";
import { getPublicPlans } from "@/lib/api/plans";
import { formatWib } from "@/lib/ads-format";
import { DISCOUNT_STATE_LABEL, discountScopeLabel, discountValueLabel } from "@/lib/discount-format";
import { formatRupiah, formatTanggalWaktuRingkas } from "@/lib/utils";

/** Di balik login, tidak ada yang bisa di-prerender. */
export const instant = false;

export const metadata: Metadata = { title: "Kode diskon" };

async function loadCode(ulid: string): Promise<AdminDiscountCodeDetail | "forbidden"> {
  try {
    return await getAdminDiscountCode(ulid);
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    if (error instanceof ApiError && error.status === 404) notFound();
    throw error;
  }
}

/**
 * Satu kode diskon dan siapa yang memakainya: tagihan ber-kode ini, terbaru
 * di atas (maks. 100 dari API). Tagihan Rp0 tidak punya transaksi Midtrans,
 * jadi di sinilah ia terlihat.
 */
export default async function AdminDiscountCodeDetailPage(props: PageProps<"/admin/diskon/[id]">) {
  const { id } = await props.params;
  const [result, publicPlans] = await Promise.all([loadCode(id), getPublicPlans()]);

  if (result === "forbidden") {
    return (
      <div className="fc-page">
        <PageHeader title="Kode diskon" />
        <div className="mt-7">
          <AccessDenied message="Anda belum diberi izin mengelola kode diskon." />
        </div>
      </div>
    );
  }

  const { data: code, redemptions } = result;
  const plans = publicPlans
    .filter((plan) => plan.price_monthly > 0 || (plan.price_yearly ?? 0) > 0)
    .map((plan) => ({ id: plan.id, name: plan.name }));

  return (
    <div className="fc-page">
      <Button variant="outline" size="sm" className="min-h-11" render={<Link href="/admin/diskon" />}>
        <ArrowLeftIcon />
        Kembali ke Kode diskon
      </Button>

      <div className="mt-5">
        <PageHeader
          title={code.code}
          description={code.description ?? undefined}
          actions={<DiscountCodeFormDialog mode="edit" code={code} plans={plans} />}
        />
      </div>

      <dl className="mt-7 grid gap-x-8 gap-y-4 rounded-card bg-fc-surface p-7 text-fc-body-sm shadow-fc-card sm:grid-cols-2 xl:grid-cols-4 max-[900px]:p-5">
        <div>
          <dt className="text-fc-muted">Potongan</dt>
          <dd className="mt-1 text-fc-h3-card font-semibold tabular-nums text-fc-ink">
            {discountValueLabel(code.type, code.value)}
          </dd>
        </div>
        <div>
          <dt className="text-fc-muted">Keadaan</dt>
          <dd className="mt-1">
            <Badge variant={code.state === "active" ? "ok" : "outline"}>{DISCOUNT_STATE_LABEL[code.state]}</Badge>
          </dd>
        </div>
        <div>
          <dt className="text-fc-muted">Terpakai</dt>
          <dd className="mt-1 tabular-nums text-fc-ink">
            {code.redeemed_count} entitas
            {code.max_redemptions !== null ? ` dari ${code.max_redemptions}` : ", tanpa batas"}
            {code.held_count > 0 && <span className="block text-fc-muted">{code.held_count} menunggu bayar</span>}
          </dd>
        </div>
        <div>
          <dt className="text-fc-muted">Berlaku untuk</dt>
          <dd className="mt-1 text-fc-ink">{discountScopeLabel(code)}</dd>
        </div>
        <div className="sm:col-span-2 xl:col-span-4">
          <dt className="text-fc-muted">Masa berlaku</dt>
          <dd className="mt-1 text-fc-ink">
            {code.starts_at ? `Mulai ${formatWib(code.starts_at)}` : "Sejak dibuat"}
            {", "}
            {code.ends_at ? `sampai ${formatWib(code.ends_at)}` : "tanpa tanggal berakhir"}
          </dd>
        </div>
      </dl>

      <section aria-labelledby="pemakaian" className="mt-7">
        <h2 id="pemakaian" className="text-fc-h3-card font-semibold text-fc-ink">
          Pemakaian
        </h2>
        {redemptions.length === 0 ? (
          <p className="mt-3 rounded-card border border-dashed border-fc-line bg-fc-surface p-8 text-center text-fc-body text-fc-muted">
            Belum ada tagihan yang memakai kode ini.
          </p>
        ) : (
          <div className="mt-4">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Tagihan</TableHead>
                  <TableHead>Status</TableHead>
                  <TableHead>Entitas</TableHead>
                  <TableHead className="text-right">Potongan</TableHead>
                  <TableHead className="text-right">Dibayar</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {redemptions.map(({ invoice, entity }) => (
                  <TableRow key={invoice.id}>
                    <TableCell>
                      <Link
                        href={`/admin/transaksi/${invoice.id}`}
                        className="inline-flex min-h-11 items-center font-medium whitespace-nowrap text-fc-primary hover:underline"
                      >
                        {invoice.number}
                      </Link>
                      <span className="block text-fc-tag font-normal whitespace-nowrap text-fc-muted">
                        {formatTanggalWaktuRingkas(invoice.issued_at)}
                      </span>
                    </TableCell>
                    <TableCell>
                      <InvoiceStatusBadge status={invoice.status} />
                    </TableCell>
                    <TableCell>
                      <span className="block text-fc-body-sm text-fc-ink">{entity?.name ?? "-"}</span>
                      <span className="block text-fc-tag font-normal text-fc-muted">
                        Paket {invoice.plan_name}, {invoice.billing_period === "yearly" ? "tahunan" : "bulanan"}
                      </span>
                    </TableCell>
                    <TableCell className="text-right text-fc-body-sm tabular-nums whitespace-nowrap text-fc-ok-ink">
                      &minus;{formatRupiah(invoice.discount_amount)}
                    </TableCell>
                    <TableCell className="text-right text-fc-body-sm tabular-nums whitespace-nowrap text-fc-ink">
                      {formatRupiah(invoice.amount)}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        )}
      </section>
    </div>
  );
}
