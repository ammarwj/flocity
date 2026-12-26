"use client";

import { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { toast } from "sonner";
import { SnapScript } from "@/components/dashboard/snap";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { formatRupiah, formatTanggal, formatTanggalWaktuRingkas } from "@/lib/utils";
import type { CheckoutResult, Invoice } from "@/lib/api/types";

const POLL_INTERVAL_MS = 4000;
const MAX_ATTEMPTS = 15; // ~1 menit — cukup untuk VA/gerai ritel yang cepat, tidak selamanya.

/**
 * Halaman sukses yang TIDAK PERNAH menulis "Berhasil!" tanpa memeriksa
 * status (CLAUDE.md "Pembayaran" — "halaman sukses tidak pernah menulis
 * status paid"). Satu-satunya penulis `invoices.status` adalah webhook
 * terverifikasi (`PaymentNotificationService`), jadi halaman ini hanya
 * MEMBACA `GET /api/invoices/{ulid}` lewat `apiFetchAuthed` di server
 * untuk render pertama (`initialInvoice`, lihat `page.tsx`), lalu client
 * component ini mem-poll endpoint publik-dibalik-login yang sama lewat
 * Route Handler kalau masih `pending` — webhook Midtrans bisa tiba
 * beberapa detik sesudah user kembali dari popup Snap.
 *
 * Berhenti setelah `MAX_ATTEMPTS` supaya tab yang ditinggal terbuka
 * tidak polling selamanya; sesudah itu tombol "Periksa status" manual.
 *
 * Tombol bayar: metode belum dipilih → popup untuk tagihan yang sama;
 * sudah dipilih → API membatalkan yang lama dan menerbitkan tagihan
 * pengganti, lalu halaman pindah ke tagihan itu.
 */
export function InvoiceStatusPoller({
  entityUlid,
  initialInvoice,
}: {
  entityUlid: string;
  initialInvoice: Invoice;
}) {
  const router = useRouter();
  const [invoice, setInvoice] = useState(initialInvoice);
  const [attempts, setAttempts] = useState(0);
  const [checking, setChecking] = useState(false);
  const [scriptReady, setScriptReady] = useState(false);
  // Selama popup terbuka polling berhenti: webhook pembatalan tagihan lama
  // akan mengganti halaman di belakangnya jadi "Gagal".
  const [paying, setPaying] = useState(false);
  const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

  async function refreshInvoice() {
    setChecking(true);
    try {
      const res = await fetch(`/api/invoices/${invoice.id}`, { cache: "no-store" });
      if (res.ok) {
        const payload = await res.json();
        if (payload?.ok) setInvoice(payload.data as Invoice);
      }
    } finally {
      setChecking(false);
    }
  }

  async function openPayment() {
    setPaying(true);
    try {
      const res = await fetch(`/api/invoices/${invoice.id}/payment`, { method: "POST" });
      const payload = await res.json();
      if (!payload.ok) {
        toast.error(payload.message ?? "Metode bayar belum bisa diganti. Coba beberapa saat lagi.");
        await refreshInvoice();
        setPaying(false);
        return;
      }

      const result = payload.data as CheckoutResult;
      const finish = () => {
        if (result.invoice.id !== invoice.id) {
          router.push(`/dashboard/entitas/${entityUlid}/langganan/selesai?invoice=${result.invoice.id}`);
          return;
        }
        setPaying(false);
        setAttempts(0);
        void refreshInvoice();
      };

      if (result.settled || !window.snap) {
        finish();
        return;
      }

      window.snap.pay(result.snap_token, {
        onSuccess: finish,
        onPending: finish,
        onClose: finish,
        onError: () => {
          toast.error("Pembayaran gagal. Coba lagi atau gunakan metode lain.");
          finish();
        },
      });
    } catch {
      toast.error("Metode bayar belum bisa diganti. Coba beberapa saat lagi.");
      setPaying(false);
    }
  }

  useEffect(() => {
    if (paying) return;
    if (invoice.status !== "pending") return;
    if (attempts >= MAX_ATTEMPTS) return;

    timerRef.current = setTimeout(async () => {
      await refreshInvoice();
      setAttempts((n) => n + 1);
    }, POLL_INTERVAL_MS);

    return () => {
      if (timerRef.current) clearTimeout(timerRef.current);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [invoice.status, attempts, paying]);

  if (invoice.status === "paid") {
    return (
      <div className="flex flex-col gap-4 rounded-panel bg-fc-surface p-7 shadow-fc-card">
        <div className="flex items-center gap-2">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">{invoice.plan_name}</h2>
          <Badge variant="ok">Lunas</Badge>
        </div>
        <p className="text-fc-body text-fc-muted">
          Pembayaran {formatRupiah(invoice.amount)} dikonfirmasi {formatTanggal(invoice.paid_at)}.
          Paket aktif sampai {formatTanggal(invoice.period_end)}.
        </p>
        <Button variant="accent" size="lg" className="self-start" render={<Link href="/dashboard" />}>
          Ke dashboard
        </Button>
      </div>
    );
  }

  if (invoice.status === "failed" || invoice.status === "expired") {
    return (
      <div className="flex flex-col gap-4 rounded-panel border-2 border-fc-danger-cta bg-fc-danger-bg p-7">
        <div className="flex items-center gap-2">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">{invoice.plan_name}</h2>
          <Badge variant="outline">{invoice.status === "expired" ? "Kedaluwarsa" : "Gagal"}</Badge>
        </div>
        <p className="text-fc-body text-fc-danger-cta">
          Pembayaran {invoice.status === "expired" ? "kedaluwarsa sebelum selesai" : "tidak berhasil"}.
          Paket belum aktif. Pilih paketnya lagi untuk mencoba ulang.
        </p>
        <Button variant="outline" size="lg" className="self-start" render={<Link href={`/dashboard/entitas/${entityUlid}/langganan`} />}>
          Pilih paket
        </Button>
      </div>
    );
  }

  // pending — tampilkan keadaan sebenarnya, jangan klaim berhasil.
  const exhausted = attempts >= MAX_ATTEMPTS;

  const method = invoice.payment_method;

  return (
    <div className="flex flex-col gap-5 rounded-panel bg-fc-surface p-7 shadow-fc-card">
      <SnapScript onReady={() => setScriptReady(true)} />
      <div>
        <div className="flex flex-wrap items-center gap-2">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">{invoice.plan_name}</h2>
          <Badge variant="outline">Menunggu pembayaran</Badge>
        </div>
        <p className="mt-2 text-fc-body text-fc-muted">
          {method
            ? "Sudah membayar? Konfirmasi bisa memakan waktu beberapa menit, dan halaman ini memperbarui dirinya sendiri."
            : "Pilih metode bayar untuk mengaktifkan paket."}
        </p>
      </div>

      <dl className="flex flex-col gap-3 border-y border-fc-line py-4 text-fc-body-sm">
        <Row label="Jumlah" value={formatRupiah(invoice.amount)} emphasize />
        <Row label="Metode bayar" value={method ?? "Belum dipilih"} />
        <Row label="Bayar sebelum" value={formatTanggalWaktuRingkas(invoice.due_at)} />
      </dl>

      <div className="flex flex-col gap-3">
        <div className="flex flex-wrap items-center gap-3">
          <Button
            variant={method ? "outline" : "accent"}
            disabled={paying || !scriptReady}
            onClick={openPayment}
          >
            {paying ? "Menyiapkan..." : method ? "Ganti metode bayar" : "Pilih metode bayar"}
          </Button>
          {exhausted && (
            <Button variant="ghost" disabled={checking || paying} onClick={refreshInvoice}>
              {checking ? "Memeriksa..." : "Periksa status"}
            </Button>
          )}
        </div>
        {method && (
          <p className="text-fc-body-sm text-fc-muted">
            Mengganti metode membatalkan pembayaran {method} yang sekarang.
          </p>
        )}
      </div>
    </div>
  );
}

function Row({ label, value, emphasize = false }: { label: string; value: string; emphasize?: boolean }) {
  return (
    <div className="flex items-center justify-between gap-4">
      <dt className="text-fc-muted">{label}</dt>
      <dd className={emphasize ? "font-semibold text-fc-ink" : "text-fc-ink-soft"}>{value}</dd>
    </div>
  );
}
