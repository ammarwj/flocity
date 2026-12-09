"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import Script from "next/script";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import type { BillingPeriod, CheckoutResult } from "@/lib/api/types";

declare global {
  interface Window {
    snap?: {
      pay: (
        token: string,
        options: {
          onSuccess: (result: unknown) => void;
          onPending: (result: unknown) => void;
          onError: (result: unknown) => void;
          onClose: () => void;
        }
      ) => void;
    };
  }
}

/**
 * Satu-satunya `"use client"` di alur checkout (keputusan user
 * 2026-12-09 poin 1, docs/phase2-progress.md Tahap 8). `snap.js` dimuat
 * di browser dengan `NEXT_PUBLIC_MIDTRANS_CLIENT_KEY`; mengklik tombol
 * ini memanggil Route Handler kita (`app/api/entities/[ulid]/checkout`)
 * untuk membuat invoice + Snap token, lalu membuka Snap sebagai POPUP di
 * atas halaman kita — user tidak pernah meninggalkan flocity.id, dan
 * `onClose` tetap meninggalkan mereka di halaman ini.
 *
 * TIDAK pernah menganggap `onSuccess` sebagai pembayaran lunas — itu
 * event klien yang bisa dipalsukan/terputus kapan saja (CLAUDE.md
 * "pembayaran berhasil hanya karena webhook terverifikasi"). Yang
 * dilakukan di sini hanya navigasi ke halaman sukses, yang lalu
 * men-GET invoice dan menampilkan status SEBENARNYA dari server.
 */
export function SnapCheckoutButton({
  entityUlid,
  planUlid,
  billingPeriod,
  label,
  variant = "accent",
}: {
  entityUlid: string;
  planUlid: string;
  billingPeriod: BillingPeriod;
  label: string;
  variant?: "default" | "accent" | "outline";
}) {
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const [scriptReady, setScriptReady] = useState(false);

  const snapUrl = process.env.NEXT_PUBLIC_MIDTRANS_SNAP_URL;
  const clientKey = process.env.NEXT_PUBLIC_MIDTRANS_CLIENT_KEY;

  async function handleClick() {
    if (!window.snap) {
      toast.error("Modul pembayaran belum siap. Coba beberapa saat lagi.");
      return;
    }

    setPending(true);

    const res = await fetch(`/api/entities/${entityUlid}/checkout`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ plan: planUlid, billing_period: billingPeriod }),
    });
    const payload = await res.json();
    setPending(false);

    if (!payload.ok) {
      toast.error(payload.message ?? "Gagal memulai pembayaran.");
      return;
    }

    const { snap_token, invoice } = payload.data as CheckoutResult;

    window.snap.pay(snap_token, {
      onSuccess: () => {
        router.push(`/dashboard/entitas/${entityUlid}/langganan/selesai?invoice=${invoice.id}`);
      },
      onPending: () => {
        router.push(`/dashboard/entitas/${entityUlid}/langganan/selesai?invoice=${invoice.id}`);
      },
      onError: () => {
        toast.error("Pembayaran gagal. Coba lagi atau gunakan metode lain.");
      },
      onClose: () => {
        // Ditutup tanpa menyelesaikan — invoice tetap `pending` di server,
        // bisa dilanjutkan dari halaman Tagihan. Tidak ada klaim sukses.
        router.push(`/dashboard/entitas/${entityUlid}/langganan/selesai?invoice=${invoice.id}`);
      },
    });
  }

  return (
    <>
      {snapUrl && clientKey && (
        <Script
          src={snapUrl}
          data-client-key={clientKey}
          onReady={() => setScriptReady(true)}
          strategy="afterInteractive"
        />
      )}
      <Button
        type="button"
        variant={variant}
        size="lg"
        disabled={pending || !snapUrl || !clientKey || !scriptReady}
        onClick={handleClick}
      >
        {pending ? "Menyiapkan pembayaran..." : !scriptReady ? "Memuat..." : label}
      </Button>
    </>
  );
}
