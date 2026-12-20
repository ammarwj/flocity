import { ChevronRightIcon } from "lucide-react";
import type { ComponentProps, ReactNode } from "react";
import { cn } from "@/lib/cn";

/**
 * Bingkai filter halaman publik (`/direktori`, `/layanan`): satu panel
 * selebar konten (sama lebar dengan hasil di bawahnya, jadi tepinya
 * segaris). Baris pertama nama + kategori, baris kedua wilayah lalu tombol
 * Cari di ujungnya: tombol ada di AKHIR alur isian (dan akhir urutan Tab),
 * bukan di atas filter yang belum diisi.
 *
 * Wilayah adalah hierarki sungguhan (provinsi › kabupaten/kota › …), jadi
 * dibaca satu baris kiri ke kanan dengan pemisah `›`, bukan grid yang
 * membuat urutannya zig-zag. Kolom wilayah inset (`bg`) supaya terbaca
 * sekunder terhadap pencarian di baris pertama.
 *
 * Bukan `"use client"`: hanya markup + kelas, dipakai dari dalam form
 * client masing-masing halaman.
 */
export function FilterPanel({ className, ...props }: ComponentProps<"form">) {
  return <form className={cn("rounded-panel bg-fc-surface shadow-fc-search", className)} {...props} />;
}

/** Baris pertama: input nama | kategori. */
export function FilterSearchRow({ children }: { children: ReactNode }) {
  return (
    <div className="flex flex-wrap items-center gap-2.5 p-2.5 max-[900px]:flex-col max-[900px]:items-stretch">
      {children}
    </div>
  );
}

/** Garis tipis di antara input nama dan kategori (hanya di layar lebar). */
export function FilterDivider() {
  return <span aria-hidden="true" className="h-7 w-px bg-fc-line max-[900px]:hidden" />;
}

export const filterQueryClass =
  "h-13 min-h-[46px] flex-[2] basis-60 border-0 shadow-none focus-visible:border-transparent max-[900px]:basis-auto";
export const filterCategoryClass =
  "h-13 min-h-[46px] flex-1 basis-48 border-0 shadow-none max-[900px]:w-full max-[900px]:basis-auto";

/**
 * Baris wilayah. `columns` menyusun kolom + pemisah untuk satu baris
 * lebar (≥1280px); di bawahnya kolom turun jadi grid dan pemisah
 * disembunyikan, urutannya dibawa posisi.
 *
 * Kelas grid ditulis utuh per jumlah tingkat (Tailwind hanya memindai
 * string literal, bukan nama kelas yang dirakit).
 */
const REGION_GRID = {
  2: "min-[1280px]:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] max-[1280px]:grid-cols-2",
  4: "min-[1280px]:grid-cols-[minmax(0,1.45fr)_auto_minmax(0,1.45fr)_auto_minmax(0,1fr)_auto_minmax(0,1fr)] max-[1280px]:grid-cols-2",
} as const;

export function FilterRegionRow({
  levels,
  action,
  children,
}: {
  levels: keyof typeof REGION_GRID;
  /** Tombol submit, ditaruh di ujung baris sesudah kolom wilayah terakhir. */
  action: ReactNode;
  children: ReactNode;
}) {
  return (
    <div className="flex items-center gap-2.5 border-t border-fc-line p-2.5 max-[900px]:flex-col max-[900px]:items-stretch">
      <fieldset className="min-w-0 flex-1">
        {/* Label "Wilayah" tidak ditampilkan: placeholder tiap kolom sudah
            menamai tingkatnya, dan lebarnya lebih berguna untuk nama seperti
            "Daerah Istimewa Yogyakarta". Pembaca layar tetap mendapat legend. */}
        <legend className="sr-only">Wilayah</legend>
        <div className={cn("grid min-w-0 items-center gap-2 max-[640px]:grid-cols-1", REGION_GRID[levels])}>
          {children}
        </div>
      </fieldset>
      {action}
    </div>
  );
}

/** Tombol Cari: tinggi sama dengan kolom wilayah (52px) di sebelahnya. */
export const filterSubmitClass = "h-13 px-10 max-[900px]:w-full";

/** Pemisah antartingkat wilayah. */
export function RegionStep() {
  return <ChevronRightIcon aria-hidden="true" className="size-4 text-fc-muted max-[1280px]:hidden" />;
}

export const regionFieldClass = "w-full";
export const regionInputClass =
  "border-transparent bg-fc-bg pl-4 focus-visible:border-fc-primary min-[900px]:text-fc-body";
