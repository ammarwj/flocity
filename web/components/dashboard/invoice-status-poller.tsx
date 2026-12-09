"use client";

import { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { formatRupiah, formatTanggal } from "@/lib/utils";
import type { Invoice } from "@/lib/api/types";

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
 */
export function InvoiceStatusPoller({ initialInvoice }: { initialInvoice: Invoice }) {
  const [invoice, setInvoice] = useState(initialInvoice);
  const [attempts, setAttempts] = useState(0);
  const [checking, setChecking] = useState(false);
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

  useEffect(() => {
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
  }, [invoice.status, attempts]);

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
          Paket belum aktif — coba lagi dari halaman paket.
        </p>
        <Button variant="outline" size="lg" className="self-start" render={<Link href="/paket" />}>
          Coba lagi
        </Button>
      </div>
    );
  }

  // pending — tampilkan keadaan sebenarnya, jangan klaim berhasil.
  const exhausted = attempts >= MAX_ATTEMPTS;

  return (
    <div className="flex flex-col gap-4 rounded-panel bg-fc-surface p-7 shadow-fc-card">
      <div className="flex items-center gap-2">
        <h2 className="text-fc-h3-card font-semibold text-fc-ink">{invoice.plan_name}</h2>
        <Badge variant="outline">Menunggu pembayaran</Badge>
      </div>
      <p className="text-fc-body text-fc-muted">
        Pembayaran sedang diproses. Untuk transfer bank atau gerai ritel, konfirmasi bisa
        memakan waktu beberapa menit — halaman ini memperbarui dirinya sendiri.
      </p>
      {exhausted ? (
        <Button variant="outline" size="lg" className="self-start" disabled={checking} onClick={refreshInvoice}>
          {checking ? "Memeriksa..." : "Periksa status"}
        </Button>
      ) : (
        <p className="text-fc-body-sm text-fc-muted">Memeriksa status secara otomatis...</p>
      )}
    </div>
  );
}
