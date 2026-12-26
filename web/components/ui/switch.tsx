"use client"

import { Switch as SwitchPrimitive } from "@base-ui/react/switch"
import { cn } from "@/lib/cn"

/**
 * Switch Flocity — shadcn tidak mengekspor komponen ini untuk base-ui,
 * jadi dibungkus langsung dari primitive dengan pola yang sama dipakai
 * `Input`/`Button` di repo ini: radius pill, warna dari token, bukan
 * ring abu default. Dipakai untuk fitur `type = 'boolean'` di editor
 * batas fitur paket (toggle), terpisah dari input angka `limit` — dua
 * kontrol berbeda untuk dua tipe data berbeda (instruksi tugas Tahap 3
 * web poin 2), bukan satu input yang dipakai untuk keduanya.
 *
 * Track 44×24px, dan area sentuhnya tetap 44×44px lewat `::after` yang
 * melebar ke atas dan bawah (skill design-system §7). Dulu track-nya sendiri
 * yang setinggi 44px, dan switch jadi elemen paling berat di tiap formulir.
 */
function Switch({
  className,
  ...props
}: SwitchPrimitive.Root.Props) {
  return (
    <SwitchPrimitive.Root
      data-slot="switch"
      className={cn(
        "peer relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-pill border border-transparent bg-fc-line transition-colors outline-none after:absolute after:-inset-x-px after:-inset-y-2.5 data-checked:bg-fc-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-fc-primary disabled:cursor-not-allowed disabled:opacity-50",
        className
      )}
      {...props}
    >
      <SwitchPrimitive.Thumb
        data-slot="switch-thumb"
        className="pointer-events-none block size-5 translate-x-px rounded-pill bg-white shadow-fc-btn-outline transition-transform data-checked:translate-x-[21px]"
      />
    </SwitchPrimitive.Root>
  )
}

export { Switch }
