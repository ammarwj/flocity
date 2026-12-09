"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { cancelScheduledDowngradeAction } from "@/app/dashboard/entitas/[ulid]/langganan/actions";

/** Nama aksi konsisten: "Batalkan penurunan" → toast "Penurunan dibatalkan". */
export function CancelDowngradeButton({ entityUlid }: { entityUlid: string }) {
  const router = useRouter();
  const [pending, setPending] = useState(false);

  async function handleClick() {
    setPending(true);
    const result = await cancelScheduledDowngradeAction(entityUlid);
    setPending(false);

    if (!result.success) {
      toast.error(result.message ?? "Gagal membatalkan penurunan paket.");
      return;
    }

    toast.success("Penurunan dibatalkan");
    router.refresh();
  }

  return (
    <Button variant="outline" size="lg" className="self-start" disabled={pending} onClick={handleClick}>
      {pending ? "Memproses..." : "Batalkan penurunan"}
    </Button>
  );
}
