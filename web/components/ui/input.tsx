import * as React from "react"
import { Input as InputPrimitive } from "@base-ui/react/input"
import { cn } from "@/lib/cn"

/**
 * Input Flo City — radius pill, tinggi 52px sesuai bar pencarian (skill
 * design-system §5). font-size 16px tetap dipertahankan supaya iOS tidak
 * memperbesar halaman saat fokus.
 */
function Input({ className, type, ...props }: React.ComponentProps<"input">) {
  return (
    <InputPrimitive
      type={type}
      data-slot="input"
      className={cn(
        "h-13 w-full min-w-0 rounded-pill border border-fc-line bg-fc-surface px-5 text-base text-fc-ink transition-colors outline-none placeholder:text-fc-muted focus-visible:border-fc-primary disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20",
        className
      )}
      {...props}
    />
  )
}

export { Input }
