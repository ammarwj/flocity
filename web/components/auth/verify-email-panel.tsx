"use client";

import { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { CircleAlertIcon, CircleCheckIcon, MailIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { ResendVerificationButton } from "@/components/auth/resend-verification-button";
import type { VerifyLink } from "@/lib/auth/verify-link";

type Status = "checking" | "verified" | "invalid" | "rate";

/**
 * Konfirmasi dijalankan sekali begitu halaman terbuka — orang sudah
 * menekan "Konfirmasi email" di emailnya; meminta klik kedua di sini
 * hanya menambah langkah. `ran` menahan efek ganda React Strict Mode
 * (dua POST = dua hit rate limit, dan yang kedua bisa membalas 429).
 *
 * POST, bukan GET: halaman ini sendiri tidak mengubah apa pun saat
 * dimuat server, jadi pemindai tautan email yang hanya mengambil HTML
 * tidak ikut memverifikasi.
 */
export function VerifyEmailPanel({ link, hasSession }: { link: VerifyLink; hasSession: boolean }) {
  const [status, setStatus] = useState<Status>("checking");
  const ran = useRef(false);

  useEffect(() => {
    if (ran.current) return;
    ran.current = true;

    (async () => {
      const res = await fetch("/api/auth/verify-email", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(link),
      });
      const payload = (await res.json().catch(() => ({}))) as { ok?: boolean; reason?: string };

      if (res.ok && payload.ok) setStatus("verified");
      else if (payload.reason === "rate") setStatus("rate");
      else setStatus("invalid");
    })();
  }, [link]);

  if (status === "checking") {
    return (
      <StatusBlock tone="neutral" icon={<MailIcon />} title="Memeriksa tautan…">
        Tunggu sebentar, halaman ini akan berubah sendiri.
      </StatusBlock>
    );
  }

  if (status === "verified") {
    return (
      <StatusBlock tone="ok" icon={<CircleCheckIcon />} title="Email Anda sudah terkonfirmasi">
        <p>Akun Flocity Anda siap dipakai.</p>
        <Button className="mt-5" render={<Link href={hasSession ? "/dashboard" : "/masuk"} />}>
          {hasSession ? "Buka dashboard" : "Masuk ke Flocity"}
        </Button>
      </StatusBlock>
    );
  }

  if (status === "rate") {
    return (
      <StatusBlock tone="alert" icon={<CircleAlertIcon />} title="Terlalu banyak percobaan">
        Tunggu satu menit, lalu muat ulang halaman ini.
      </StatusBlock>
    );
  }

  return (
    <StatusBlock tone="alert" icon={<CircleAlertIcon />} title="Tautan ini tidak bisa dipakai lagi">
      <p>
        Tautan konfirmasi berlaku 60 menit. Minta tautan baru, lalu buka email terbaru dari Flocity.
      </p>
      <div className="mt-5">
        {hasSession ? (
          <ResendVerificationButton />
        ) : (
          <>
            <Button render={<Link href="/masuk" />}>Masuk untuk minta tautan baru</Button>
            <p className="mt-3 text-fc-body-sm text-fc-muted">
              Sesudah masuk, tombol &quot;Kirim tautan baru&quot; ada di halaman Entitas saya.
            </p>
          </>
        )}
      </div>
    </StatusBlock>
  );
}

function StatusBlock({
  tone,
  icon,
  title,
  children,
}: {
  tone: "neutral" | "ok" | "alert";
  icon: React.ReactNode;
  title: string;
  children: React.ReactNode;
}) {
  const iconTone =
    tone === "ok"
      ? "bg-fc-ok-bg text-fc-ok-ink"
      : tone === "alert"
        ? "bg-fc-danger-bg text-fc-danger-cta"
        : "bg-fc-tint-default text-fc-primary";

  return (
    <div role={tone === "neutral" ? "status" : undefined} aria-live="polite" className="flex items-start gap-4">
      <span className={`grid size-12 shrink-0 place-items-center rounded-icon [&_svg]:size-6 ${iconTone}`} aria-hidden>
        {icon}
      </span>
      <div className="min-w-0 pt-1 text-fc-body text-fc-ink-soft">
        <h2 className="text-fc-h3-card font-semibold text-fc-ink">{title}</h2>
        <div className="mt-1.5">{children}</div>
      </div>
    </div>
  );
}
