"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { CheckIcon, ChevronsUpDownIcon, PlusIcon } from "lucide-react";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import type { SidebarEntity } from "@/components/shell/sidebar-pref";
import { textColorForTint, tintOrDefault } from "@/lib/tint-contrast";
import { cn } from "@/lib/cn";

/**
 * Inisial entitas di atas tint kategorinya — pola yang sama dengan kartu
 * di `/dashboard`, jadi entitas yang sama terlihat sama di kedua tempat.
 * Warna teks dihitung dari kecerahan tint, bukan dari slug kategori.
 */
function Monogram({ entity, size }: { entity: SidebarEntity; size: "md" | "sm" }) {
  const tint = tintOrDefault(entity.tint);
  return (
    <span
      aria-hidden
      className={cn(
        "flex shrink-0 items-center justify-center rounded-dot font-bold",
        size === "md" ? "size-9 text-fc-nav" : "size-7 text-fc-tag"
      )}
      style={{ backgroundColor: tint, color: textColorForTint(tint) }}
    >
      {entity.name.trim().charAt(0).toUpperCase() || "?"}
    </span>
  );
}

/**
 * Bagian yang sedang dibuka ("galeri", "formulir", …) dari path entitas,
 * supaya pindah entitas membuka bagian yang sama di entitas tujuan.
 * Halaman turunan (`formulir/<id>/kiriman`) dibawa ke akar bagiannya —
 * id formulir milik entitas lama tidak berarti apa-apa di entitas baru.
 */
function sectionOf(pathname: string): string {
  const match = pathname.match(/^\/dashboard\/entitas\/[^/]+\/([^/]+)/);
  return match ? `/${match[1]}` : "";
}

/**
 * Pemilih entitas — kartu "sedang mengelola" di sidebar dashboard.
 * Menjawab dua keluhan sekaligus: menu entitas tidak lagi hilang di luar
 * halaman entitas, dan pindah entitas tidak perlu kembali ke daftar.
 */
export function EntitySwitcher({
  entities,
  current,
  pathname,
  collapsed,
  onNavigate,
}: {
  entities: SidebarEntity[];
  current: SidebarEntity | null;
  pathname: string;
  collapsed: boolean;
  onNavigate: () => void;
}) {
  const router = useRouter();

  if (entities.length === 0 && !current) {
    return (
      <Link
        href="/dashboard/entitas/baru"
        onClick={onNavigate}
        aria-label="Tambah entitas pertama"
        className={cn(
          "flex min-h-11 items-center gap-3 rounded-float border border-dashed border-fc-deep-ink/40 px-3 py-2.5 text-fc-nav font-semibold text-white transition-colors duration-200 hover:bg-fc-deep-hover",
          collapsed && "lg:justify-center lg:px-0"
        )}
      >
        <PlusIcon className="size-[18px] shrink-0" aria-hidden />
        <span className="truncate lg:group-data-[collapsed=true]/sidebar:sr-only">
          Tambah entitas pertama
        </span>
      </Link>
    );
  }

  const section = sectionOf(pathname);

  function goTo(id: string) {
    onNavigate();
    router.push(`/dashboard/entitas/${id}${section}`);
  }

  return (
    <DropdownMenu>
      <DropdownMenuTrigger
        aria-label={current ? `Sedang mengelola ${current.name}. Ganti entitas` : "Pilih entitas"}
        render={
          <button
            type="button"
            className={cn(
              "flex w-full items-center gap-3 rounded-float border border-fc-deep-line bg-fc-deep-hover p-2.5 text-left transition-colors duration-200 hover:border-fc-deep-ink/40 data-[popup-open]:border-fc-deep-ink/50",
              collapsed && "lg:justify-center lg:border-transparent lg:bg-transparent lg:p-1"
            )}
          />
        }
      >
        {current ? (
          <Monogram entity={current} size="md" />
        ) : (
          <span className="size-9 shrink-0 rounded-dot bg-fc-deep-line" aria-hidden />
        )}
        <span className={cn("min-w-0 flex-1", collapsed && "lg:hidden")}>
          <span className="block truncate text-fc-nav font-semibold text-white">
            {current?.name ?? "Memuat entitas…"}
          </span>
          <span className="block truncate text-fc-body-sm text-fc-deep-ink">
            {current?.categoryName ?? "Tanpa kategori"}
          </span>
        </span>
        <ChevronsUpDownIcon
          className={cn("size-4 shrink-0 text-fc-deep-ink", collapsed && "lg:hidden")}
          aria-hidden
        />
      </DropdownMenuTrigger>

      <DropdownMenuContent
        side={collapsed ? "right" : "bottom"}
        sideOffset={collapsed ? 14 : 6}
        className="w-[264px] max-w-[calc(100vw-32px)]"
      >
        <DropdownMenuGroup>
          <DropdownMenuLabel className="px-2.5 pt-1.5 pb-1 text-fc-tag font-semibold text-fc-muted">
            Entitas Anda
          </DropdownMenuLabel>
          {entities.map((entity) => {
            const isCurrent = entity.id === current?.id;
            return (
              <DropdownMenuItem
                key={entity.id}
                onClick={() => goTo(entity.id)}
                className="min-h-11 gap-2.5 rounded-dot px-2.5 py-1.5"
              >
                <Monogram entity={entity} size="sm" />
                <span className="min-w-0 flex-1">
                  <span
                    className={cn(
                      "block truncate text-fc-nav text-fc-ink",
                      isCurrent ? "font-semibold" : "font-medium"
                    )}
                  >
                    {entity.name}
                  </span>
                  <span className="block truncate text-fc-tag text-fc-muted">
                    {entity.isPublished ? "Tampil di direktori" : "Draf, belum terlihat warga"}
                  </span>
                </span>
                {isCurrent && <CheckIcon className="size-4 text-fc-primary" aria-label="Sedang dikelola" />}
              </DropdownMenuItem>
            );
          })}
        </DropdownMenuGroup>
        <DropdownMenuSeparator className="my-1.5 bg-fc-line" />
        <DropdownMenuItem
          onClick={() => {
            onNavigate();
            router.push("/dashboard/entitas/baru");
          }}
          className="min-h-11 gap-2.5 rounded-dot px-2.5 text-fc-nav font-semibold text-fc-primary"
        >
          <span className="flex size-7 items-center justify-center rounded-dot bg-fc-bg-hero" aria-hidden>
            <PlusIcon className="size-4" />
          </span>
          Tambah entitas
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
