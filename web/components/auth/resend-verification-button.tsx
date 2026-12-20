"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";

/**
 * "Kirim tautan baru" — butuh sesi (`/api/auth/resend-verification`).
 * Dipakai di halaman `/verifikasi-email` (tautan kedaluwarsa) dan di
 * pemberitahuan email belum dikonfirmasi di `/dashboard`. Hasilnya
 * ditulis di tempat, bukan toast: kalimat "sudah dikirim ke …" adalah
 * keadaan yang orang perlu baca ulang sambil membuka kotak masuk.
 */
export function ResendVerificationButton({
  variant = "default",
}: {
  variant?: "default" | "outline";
}) {
  const [state, setState] = useState<"idle" | "pending" | "sent" | "error">("idle");
  const [message, setMessage] = useState<string | null>(null);

  async function resend() {
    setState("pending");
    setMessage(null);
    const res = await fetch("/api/auth/resend-verification", { method: "POST" });
    const payload = (await res.json().catch(() => ({}))) as { ok?: boolean; message?: string };

    if (res.ok && payload.ok) {
      setState("sent");
      return;
    }
    setState("error");
    setMessage(
      res.status === 429
        ? "Tautan baru baru saja diminta. Tunggu beberapa menit, lalu coba lagi."
        : (payload.message ?? "Tautan baru belum bisa dikirim. Coba lagi beberapa saat lagi.")
    );
  }

  if (state === "sent") {
    return (
      <p role="status" className="text-fc-body font-medium text-fc-ok-ink">
        Tautan baru sudah dikirim. Buka email terbaru dari Flocity, tautannya berlaku 60 menit.
      </p>
    );
  }

  return (
    <div className="flex flex-col items-start gap-2">
      <Button type="button" variant={variant} onClick={resend} disabled={state === "pending"}>
        {state === "pending" ? "Mengirim..." : "Kirim tautan baru"}
      </Button>
      {message && (
        <p role="alert" className="text-fc-body-sm text-fc-danger-cta">
          {message}
        </p>
      )}
    </div>
  );
}
