"use client"

import { Toaster as Sonner, type ToasterProps } from "sonner"
import { CircleCheckIcon, InfoIcon, TriangleAlertIcon, OctagonXIcon, Loader2Icon } from "lucide-react"

/**
 * Toaster hanya untuk hasil aksi ("Dipublikasikan", "Tersimpan") — skill
 * design-system §7, CLAUDE.md "Error field inline, bukan toast". Theme
 * dipaksa "light": Flo City belum punya dark mode (§7 "Dark mode belum
 * ada"); `next-themes` (bawaan shadcn) akan ikut preferensi sistem kalau
 * tidak dipaksa, dan itu dark mode setengah jalan untuk satu komponen saja.
 */
const Toaster = ({ ...props }: ToasterProps) => {
  return (
    <Sonner
      theme="light"
      className="toaster group"
      icons={{
        success: (
          <CircleCheckIcon className="size-4" />
        ),
        info: (
          <InfoIcon className="size-4" />
        ),
        warning: (
          <TriangleAlertIcon className="size-4" />
        ),
        error: (
          <OctagonXIcon className="size-4" />
        ),
        loading: (
          <Loader2Icon className="size-4 animate-spin" />
        ),
      }}
      style={
        {
          "--normal-bg": "var(--color-fc-surface)",
          "--normal-text": "var(--color-fc-ink)",
          "--normal-border": "var(--color-fc-line)",
          "--border-radius": "var(--radius-float)",
        } as React.CSSProperties
      }
      toastOptions={{
        classNames: {
          toast: "cn-toast shadow-fc-float",
        },
      }}
      {...props}
    />
  )
}

export { Toaster }
