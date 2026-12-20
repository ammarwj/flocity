"use client"

import * as React from "react"
import { Combobox as ComboboxPrimitive } from "@base-ui/react/combobox"
import { cn } from "@/lib/cn"
import { CheckIcon, ChevronDownIcon, XIcon } from "lucide-react"

export type SearchableSelectOption = { value: string; label: string }

/**
 * Pilihan yang bisa diketik untuk dicari — untuk daftar panjang (38
 * provinsi, ratusan kabupaten/kota) di mana `Select` biasa memaksa
 * scroll satu per satu. Dibangun di atas `Combobox` Base UI (sudah
 * terpasang, sama keluarga dengan `Select`), bukan combobox tulisan
 * sendiri: navigasi keyboard, ARIA, dan penyaringan dari library.
 *
 * Kontraknya sengaja sama dengan pemakaian `Select` di project ini:
 * nilai berupa string, `""` berarti "belum dipilih / semua". Tombol X
 * mengosongkan pilihan, jadi tidak perlu opsi "Semua …" di dalam daftar.
 *
 * Gaya mengikuti `Select` (skill design-system §3 §5): input radius
 * pill, popup radius float + bayangan biru-dingin. Item minimal 44px
 * (target sentuh).
 */
function SearchableSelect({
  options,
  value,
  onValueChange,
  placeholder,
  emptyText = "Tidak ada yang cocok.",
  disabled,
  className,
  inputClassName,
  id,
  "aria-label": ariaLabel,
  "aria-invalid": ariaInvalid,
}: {
  options: SearchableSelectOption[]
  value: string
  onValueChange: (value: string) => void
  placeholder?: string
  emptyText?: string
  disabled?: boolean
  className?: string
  /** Untuk kolom di dalam bar pill tanpa border (`/direktori`, `/layanan`). */
  inputClassName?: string
  /** Untuk `<Label htmlFor>`. */
  id?: string
  "aria-label"?: string
  "aria-invalid"?: boolean
}) {
  const selected = options.find((option) => option.value === value) ?? null

  return (
    <ComboboxPrimitive.Root
      items={options}
      value={selected}
      onValueChange={(option) => onValueChange(option?.value ?? "")}
      isItemEqualToValue={(item, current) => item.value === current.value}
      itemToStringLabel={(option) => option.label}
      disabled={disabled}
    >
      <div data-slot="searchable-select" className={cn("relative w-fit", className)}>
        <ComboboxPrimitive.Input
          id={id}
          aria-label={ariaLabel}
          aria-invalid={ariaInvalid || undefined}
          placeholder={placeholder}
          className={cn(
            "h-13 min-h-[46px] w-full min-w-0 rounded-pill border border-fc-line bg-fc-surface pl-5 text-base text-ellipsis text-fc-ink transition-colors outline-none placeholder:text-fc-muted focus-visible:border-fc-primary disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20",
            selected ? "pr-12" : "pr-11",
            inputClassName
          )}
        />
        {/* Satu ikon di kanan, bukan dua: panah saat kosong, X saat sudah
            terisi. Panah hanya penanda — klik kolom sudah membuka daftar
            (`openOnInputClick`, default Base UI). X adalah tombol 44px
            (target sentuh). Dua ikon berdampingan memakan ~84px dan
            memotong nama seperti "Nusa Tenggara Timur" di kolom sempit. */}
        {selected ? (
          <ComboboxPrimitive.Clear
            aria-label="Hapus pilihan"
            className="absolute inset-y-0 right-1 my-auto flex size-11 items-center justify-center rounded-pill text-fc-muted outline-none hover:text-fc-ink focus-visible:ring-2 focus-visible:ring-fc-primary"
          >
            <XIcon className="size-4" />
          </ComboboxPrimitive.Clear>
        ) : (
          <ComboboxPrimitive.Icon className="pointer-events-none absolute inset-y-0 right-4 flex items-center text-fc-muted">
            <ChevronDownIcon className="size-4" />
          </ComboboxPrimitive.Icon>
        )}
      </div>

      <ComboboxPrimitive.Portal>
        <ComboboxPrimitive.Positioner sideOffset={4} className="isolate z-50">
          <ComboboxPrimitive.Popup className="w-(--anchor-width) min-w-48 origin-(--transform-origin) overflow-hidden rounded-float bg-popover text-popover-foreground shadow-fc-float duration-100 data-open:animate-in data-open:fade-in-0 data-open:zoom-in-95 data-closed:animate-out data-closed:fade-out-0 data-closed:zoom-out-95">
            <ComboboxPrimitive.Empty className="px-4 py-3 text-fc-body-sm text-fc-muted empty:hidden">
              {emptyText}
            </ComboboxPrimitive.Empty>
            <ComboboxPrimitive.List className="max-h-[min(var(--available-height),18rem)] overflow-y-auto p-1 empty:hidden">
              {(option: SearchableSelectOption) => (
                <ComboboxPrimitive.Item
                  key={option.value}
                  value={option}
                  className="relative flex min-h-11 w-full cursor-default items-center rounded-dot py-2 pr-9 pl-3 text-sm outline-hidden select-none data-highlighted:bg-accent data-highlighted:text-accent-foreground data-disabled:pointer-events-none data-disabled:opacity-50"
                >
                  {option.label}
                  <ComboboxPrimitive.ItemIndicator className="pointer-events-none absolute right-3 flex size-4 items-center justify-center">
                    <CheckIcon className="size-4" />
                  </ComboboxPrimitive.ItemIndicator>
                </ComboboxPrimitive.Item>
              )}
            </ComboboxPrimitive.List>
          </ComboboxPrimitive.Popup>
        </ComboboxPrimitive.Positioner>
      </ComboboxPrimitive.Portal>
    </ComboboxPrimitive.Root>
  )
}

export { SearchableSelect }
