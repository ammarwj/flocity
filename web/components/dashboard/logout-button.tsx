"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { LogOutIcon } from "lucide-react";
import { Button } from "@/components/ui/button";

/** Satu-satunya bagian client di top bar dashboard — tombol keluar. */
export function LogoutButton() {
  const router = useRouter();
  const [pending, setPending] = useState(false);

  async function handleLogout() {
    setPending(true);
    await fetch("/api/auth/logout", { method: "POST" });
    router.push("/");
    router.refresh();
  }

  return (
    <Button variant="ghost" size="sm" className="min-h-11" disabled={pending} onClick={handleLogout}>
      <LogOutIcon />
      Keluar
    </Button>
  );
}
