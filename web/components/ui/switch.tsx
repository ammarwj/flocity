"use client"

import { Switch as SwitchPrimitive } from "@base-ui/react/switch"
import { cn } from "@/lib/cn"

/**
 * Switch Flo City — shadcn tidak mengekspor komponen ini untuk base-ui,
 * jadi dibungkus langsung dari primitive dengan pola yang sama dipakai
 * `Input`/`Button` di repo ini: radius pill, warna dari token, bukan
 * ring abu default. Dipakai untuk fitur `type = 'boolean'` di editor
 * batas fitur paket (toggle), terpisah dari input angka `limit` — dua
 * kontrol berbeda untuk dua tipe data berbeda (instruksi tugas Tahap 3
 * web poin 2), bukan satu input yang dipakai untuk keduanya.
 *
 * Track `h-11` (44px) — bukan ukuran switch khas yang lebih kecil
 * (biasanya ~24–31px) — supaya area klik SESUNGGUHNYA memenuhi target
 * sentuh ≥44px (skill design-system §7), bukan area klik transparan
 * yang lebih besar dari tampilannya. Diukur lewat CDP di 390px: tanpa
 * ini, 37 kontrol (`span`/`input` tersembunyi) di dialog editor fitur
 * terdeteksi <44px.
 */
function Switch({
  className,
  ...props
}: SwitchPrimitive.Root.Props) {
  return (
    <SwitchPrimitive.Root
      data-slot="switch"
      className={cn(
        "peer inline-flex h-11 w-20 shrink-0 cursor-pointer items-center rounded-pill border border-transparent bg-fc-line transition-colors outline-none data-checked:bg-fc-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-fc-primary disabled:cursor-not-allowed disabled:opacity-50",
        className
      )}
      {...props}
    >
      <SwitchPrimitive.Thumb
        data-slot="switch-thumb"
        className="pointer-events-none block size-9 translate-x-1 rounded-pill bg-white shadow-fc-btn-outline transition-transform data-checked:translate-x-10"
      />
    </SwitchPrimitive.Root>
  )
}

export { Switch }
