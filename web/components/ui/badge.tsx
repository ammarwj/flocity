import { mergeProps } from "@base-ui/react/merge-props"
import { useRender } from "@base-ui/react/use-render"
import { cva, type VariantProps } from "class-variance-authority"
import { cn } from "@/lib/cn"

/**
 * Badge/Tag Flo City — 12px/600, pill, padding 4px 10px (skill design-system
 * §5). Badge adalah keterangan keadaan: berbunyi apa adanya, tidak pernah
 * bisa diklik — jangan diberi variant interaktif baru di sini.
 */
const badgeVariants = cva(
  "group/badge inline-flex h-auto w-fit shrink-0 items-center justify-center gap-1 overflow-hidden rounded-pill border border-transparent px-2.5 py-1 text-fc-tag font-semibold whitespace-nowrap [&>svg]:pointer-events-none [&>svg]:size-3!",
  {
    variants: {
      variant: {
        default: "bg-fc-tint-default text-fc-primary-ink",
        ok: "bg-fc-ok-bg text-fc-ok-ink",
        sponsor: "bg-fc-sponsor-bg text-fc-sponsor-ink",
        outline: "border-fc-line text-fc-ink-soft",
      },
    },
    defaultVariants: {
      variant: "default",
    },
  }
)

function Badge({
  className,
  variant = "default",
  render,
  ...props
}: useRender.ComponentProps<"span"> & VariantProps<typeof badgeVariants>) {
  return useRender({
    defaultTagName: "span",
    props: mergeProps<"span">(
      {
        className: cn(badgeVariants({ variant }), className),
      },
      props
    ),
    render,
    state: {
      slot: "badge",
      variant,
    },
  })
}

export { Badge, badgeVariants }
