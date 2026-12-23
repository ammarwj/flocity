"use client";

import { useState } from "react";
import { ArrowLeftIcon } from "lucide-react";
import { Button } from "@/components/ui/button";

/**
 * "Kembali ke akun admin": satu-satunya jalan keluar dari sesi "masuk
 * sebagai". Navigasi penuh (`location.assign`), bukan `router.push`, supaya
 * tidak ada satu pun komponen yang masih memegang data akun pengguna tadi.
 *
 * Gagal ditampilkan DI tombolnya (bilah setinggi tetap tidak punya ruang
 * untuk baris pesan), lalu tombolnya bisa ditekan lagi.
 */
export function ImpersonationReturnButton() {
  const [pending, setPending] = useState(false);
  const [failed, setFailed] = useState(false);

  async function handleReturn() {
    setPending(true);
    setFailed(false);
    try {
      const res = await fetch("/api/auth/impersonation/stop", { method: "POST" });
      const body = (await res.json()) as { ok: boolean; redirectTo?: string };
      if (body.ok && body.redirectTo) {
        window.location.assign(body.redirectTo);
        return;
      }
    } catch {
      // Ditampilkan di label tombol.
    }
    setPending(false);
    setFailed(true);
  }

  const label = pending ? "Kembali…" : failed ? "Gagal, coba lagi" : "Kembali ke akun admin";

  return (
    <Button
      size="sm"
      disabled={pending}
      onClick={handleReturn}
      aria-live="polite"
      // Tampil 32px supaya bilah tetap 40px; area sentuh tetap 44px lewat
      // `after` yang melebar ke atas-bawah (target sentuh ≥44px, CLAUDE.md).
      className="relative h-8 min-h-8 shrink-0 px-3.5 text-fc-body-sm after:absolute after:inset-x-0 after:-inset-y-1.5 after:content-['']"
    >
      <ArrowLeftIcon />
      <span className="max-sm:hidden">{label}</span>
      <span className="sm:hidden">{pending ? "Kembali…" : failed ? "Coba lagi" : "Kembali"}</span>
    </Button>
  );
}
