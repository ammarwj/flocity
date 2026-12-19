import * as React from "react"
import { cn } from "@/lib/cn"

/**
 * Textarea Flo City — radius float (16px, bukan radius pill input
 * sebaris) karena textarea punya tinggi multi-baris, lebih dekat ke
 * kartu mengapung daripada ke input/tombol (skill design-system §3).
 * Border dan fokus disamakan dengan `Input`.
 */
function Textarea({ className, ...props }: React.ComponentProps<"textarea">) {
  return (
    <textarea
      data-slot="textarea"
      className={cn(
        "flex field-sizing-content min-h-24 w-full rounded-float border border-fc-line bg-fc-surface px-4 py-3 text-base text-fc-ink transition-colors outline-none placeholder:text-fc-muted focus-visible:border-fc-primary disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20",
        className
      )}
      {...props}
    />
  )
}

export { Textarea }
