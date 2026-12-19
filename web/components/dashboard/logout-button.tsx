"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { LogOutIcon } from "lucide-react";
import { Button } from "@/components/ui/button";

/**
 * Tombol keluar. `tone="deep"` untuk dipakai di atas bingkai aplikasi
 * biru laut (sidebar): ghost bawaan memakai teks gelap yang tidak terbaca
 * di sana.
 */
export function LogoutButton({ tone = "light" }: { tone?: "light" | "deep" }) {
  const router = useRouter();
  const [pending, setPending] = useState(false);

  async function handleLogout() {
    setPending(true);
    await fetch("/api/auth/logout", { method: "POST" });
    router.push("/");
    router.refresh();
  }

  if (tone === "deep") {
    return (
      <button
        type="button"
        disabled={pending}
        onClick={handleLogout}
        className="flex min-h-11 w-full items-center gap-3 rounded-pill px-3.5 text-left text-fc-nav font-medium whitespace-nowrap text-white/85 transition-colors duration-200 hover:bg-fc-deep-hover hover:text-white disabled:opacity-60 lg:group-data-[collapsed=true]/sidebar:justify-center lg:group-data-[collapsed=true]/sidebar:px-0"
      >
        <LogOutIcon className="size-[18px] shrink-0" aria-hidden />
        {/* `sr-only` saat sidebar diciutkan: ikon tetap punya nama aksesibel. */}
        <span className="truncate lg:group-data-[collapsed=true]/sidebar:sr-only">
          {pending ? "Keluar…" : "Keluar"}
        </span>
      </button>
    );
  }

  return (
    <Button variant="ghost" size="sm" className="min-h-11" disabled={pending} onClick={handleLogout}>
      <LogOutIcon />
      Keluar
    </Button>
  );
}
