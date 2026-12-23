"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";

/** Akun lama yang sudah masuk menerima undangan dari tautan email. */
export function AcceptInvitationButton({ token }: { token: string }) {
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);

  async function handleAccept() {
    setPending(true);
    setMessage(null);

    const res = await fetch(`/api/invitation-links/${token}/accept`, { method: "POST" });
    const payload = (await res.json().catch(() => ({}))) as { ok?: boolean; message?: string; redirectTo?: string };

    if (!payload.ok) {
      setMessage(
        res.status === 404
          ? "Undangan ini sudah tidak berlaku, atau ditujukan ke akun lain."
          : (payload.message ?? "Gagal menerima undangan.")
      );
      setPending(false);
      return;
    }

    router.push(payload.redirectTo?.startsWith("/") ? payload.redirectTo : "/dashboard");
    router.refresh();
  }

  return (
    <div className="flex flex-col gap-3">
      {message && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {message}
        </p>
      )}
      <Button size="lg" className="w-full" disabled={pending} onClick={handleAccept}>
        {pending ? "Menyimpan..." : "Terima undangan"}
      </Button>
    </div>
  );
}
