import type { Metadata } from "next";
import Link from "next/link";
import { AccessDenied } from "@/components/admin/access-denied";
import { TransactionFilters } from "@/components/admin/transaction-filters";
import { InvoiceStatusBadge } from "@/components/dashboard/invoice-status-badge";
import { PageHeader } from "@/components/shell/page-header";
import { Pagination } from "@/components/ui/pagination";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { listAdminPayments } from "@/lib/api/admin";
import type { AdminCollection, AdminPayment } from "@/lib/api/admin-types";
import { ApiError } from "@/lib/api/client";
import { fraudStatusLabel, paymentTypeLabel } from "@/lib/payment-labels";
import { formatRupiah, formatTanggalWaktuRingkas } from "@/lib/utils";

/** Di balik login, tidak ada yang bisa di-prerender (lihat `app/admin/audit-log/page.tsx`). */
export const instant = false;

export const metadata: Metadata = { title: "Transaksi" };

type Filters = { status?: string; q?: string; page: number };

async function loadPayments(filters: Filters): Promise<AdminCollection<AdminPayment> | "forbidden"> {
  try {
    return await listAdminPayments(filters);
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

function param(value: string | string[] | undefined): string | undefined {
  return typeof value === "string" && value !== "" ? value : undefined;
}

/**
 * Daftar transaksi Midtrans untuk staf platform (gate `payments.view` di
 * API). Hanya-baca dengan sengaja: tidak ada tombol "tandai lunas" di mana
 * pun, karena satu-satunya penulis status pembayaran adalah webhook
 * terverifikasi (CLAUDE.md "Pembayaran", PRD §8.6).
 */
export default async function AdminTransactionsPage(props: PageProps<"/admin/transaksi">) {
  const searchParams = await props.searchParams;
  const filters: Filters = {
    status: param(searchParams.status),
    q: param(searchParams.q),
    page: Number(param(searchParams.page) ?? 1) || 1,
  };

  const result = await loadPayments(filters);

  const header = (
    <PageHeader
      title="Transaksi"
      description="Setiap percobaan bayar lewat Midtrans, terbaru di atas. Cocokkan order id atau transaction id dengan dashboard Midtrans saat menelusuri pembayaran."
    />
  );

  if (result === "forbidden") {
    return (
      <div className="fc-page">
        {header}
        <div className="mt-7">
          <AccessDenied message="Anda tidak berhak melihat transaksi pembayaran." />
        </div>
      </div>
    );
  }

  const filtered = Boolean(filters.status || filters.q);

  return (
    <div className="fc-page">
      {header}

      <div className="mt-7">
        <TransactionFilters status={filters.status ?? ""} q={filters.q ?? ""} />
      </div>

      {result.data.length === 0 ? (
        <div className="mt-5 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">
            {filtered
              ? "Tidak ada transaksi yang cocok. Periksa lagi order id atau transaction id-nya, atau pilih Semua status."
              : "Belum ada transaksi. Transaksi muncul di sini begitu pemilik entitas memulai pembayaran paket."}
          </p>
        </div>
      ) : (
        <div className="mt-5 flex flex-col gap-4">
          <Table>
            <TableHeader>
              <TableRow>
                {/* Urutan kolom = urutan pertanyaan saat menelusuri: order
                    mana, sudah dibayar atau belum, berapa, milik siapa. Di
                    ponsel tabel bergeser ke samping, jadi yang penting di kiri. */}
                <TableHead>Order id</TableHead>
                <TableHead>Status</TableHead>
                <TableHead className="text-right">Jumlah</TableHead>
                <TableHead>Entitas</TableHead>
                <TableHead>Metode</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {result.data.map((payment) => (
                <TransactionRow key={payment.id} payment={payment} />
              ))}
            </TableBody>
          </Table>

          <Pagination
            currentPage={result.meta.current_page}
            lastPage={result.meta.last_page}
            buildHref={(targetPage) => {
              const qs = new URLSearchParams();
              if (filters.status) qs.set("status", filters.status);
              if (filters.q) qs.set("q", filters.q);
              qs.set("page", String(targetPage));
              return `/admin/transaksi?${qs}`;
            }}
          />
        </div>
      )}
    </div>
  );
}

function TransactionRow({ payment }: { payment: AdminPayment }) {
  const fraud = payment.fraud_status && payment.fraud_status !== "accept"
    ? fraudStatusLabel(payment.fraud_status)
    : null;

  return (
    <TableRow>
      <TableCell>
        {payment.invoice ? (
          <Link
            href={`/admin/transaksi/${payment.invoice.id}`}
            className="inline-flex min-h-11 items-center font-medium whitespace-nowrap text-fc-primary hover:underline"
          >
            {payment.gateway_order_id}
          </Link>
        ) : (
          <span className="font-medium whitespace-nowrap text-fc-ink">{payment.gateway_order_id}</span>
        )}
        <span className="block text-fc-tag font-normal whitespace-nowrap text-fc-muted">
          {formatTanggalWaktuRingkas(payment.created_at)}
        </span>
      </TableCell>
      <TableCell>
        <InvoiceStatusBadge status={payment.status} />
        {fraud && <span className="mt-1 block text-fc-tag font-medium text-fc-danger-cta">{fraud}</span>}
      </TableCell>
      <TableCell className="text-right tabular-nums whitespace-nowrap text-fc-body-sm text-fc-ink">
        {formatRupiah(payment.amount)}
      </TableCell>
      <TableCell>
        <span className="block text-fc-body-sm text-fc-ink">{payment.entity?.name ?? "-"}</span>
        {payment.invoice && (
          <span className="block text-fc-tag font-normal text-fc-muted">
            Paket {payment.invoice.plan_name}, {payment.invoice.billing_period === "yearly" ? "tahunan" : "bulanan"}
          </span>
        )}
      </TableCell>
      <TableCell className="text-fc-body-sm text-fc-ink-soft">{paymentTypeLabel(payment.payment_type)}</TableCell>
    </TableRow>
  );
}
