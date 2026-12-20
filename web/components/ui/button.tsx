import { Button as ButtonPrimitive } from "@base-ui/react/button"
import { cva, type VariantProps } from "class-variance-authority"
import { cn } from "@/lib/cn"

/**
 * Tombol Flocity — skill design-system §5.
 * Radius pill (99px), tinggi minimal 44px (ukuran default & lg; "sm" dipadatkan
 * hanya untuk dipakai di dalam kartu, lihat skill §5 "padat 8px 18px, tinggi min 36px").
 * Hover: naik 2px, tidak ada perubahan warna tambahan.
 * Bayangan selalu biru-dingin, tidak pernah hitam.
 */
const buttonVariants = cva(
  "group/button inline-flex shrink-0 items-center justify-center rounded-pill border border-transparent bg-clip-padding text-fc-btn font-semibold whitespace-nowrap transition-[translate,box-shadow,background-color,color,border-color] duration-200 outline-none select-none hover:-translate-y-0.5 active:translate-y-0 disabled:pointer-events-none disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4",
  {
    variants: {
      variant: {
        default: "bg-fc-primary text-white shadow-fc-btn hover:bg-fc-primary",
        outline:
          "border-fc-line bg-fc-surface text-fc-primary shadow-fc-btn-outline hover:bg-fc-surface",
        accent: "bg-fc-accent text-fc-ink shadow-fc-btn-accent hover:bg-fc-accent",
        danger: "bg-fc-danger-cta text-white shadow-fc-btn hover:bg-fc-danger-cta",
        ghost: "hover:bg-fc-bg-hero hover:text-fc-ink",
        link: "text-fc-primary underline-offset-4 hover:underline",
      },
      size: {
        default: "h-11 gap-1.5 px-6",
        lg: "h-12 gap-2 px-9 text-base",
        sm: "h-9 min-h-9 gap-1 px-[18px]",
        icon: "size-11",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
)

function Button({
  className,
  variant = "default",
  size = "default",
  ...props
}: ButtonPrimitive.Props & VariantProps<typeof buttonVariants>) {
  return (
    <ButtonPrimitive
      data-slot="button"
      className={cn(buttonVariants({ variant, size, className }))}
      // `render` dipakai di seluruh aplikasi untuk memberi rupa tombol
      // pada `<Link>` ("Masuk", "Daftar Gratis", "Lihat semua paket",
      // "Ubah paket"). Base UI menganggap setiap Button sebagai
      // `<button>` native kecuali diberi tahu sebaliknya, dan elemen
      // yang dirender BUKAN `<button>` kehilangan semantik tombolnya —
      // peringatannya muncul di konsol setiap halaman ber-CTA
      // (`/paket` menyalakan tiga sekaligus).
      //
      // Dibereskan SEKALI di sini, bukan dengan menambah
      // `nativeButton={false}` di tiap pemanggil: skill design-system §8
      // "sesuaikan sekali di komponen dasarnya, jangan menambal di tiap
      // pemanggil". Pemanggil yang memang ingin `<button>` native tidak
      // mengirim `render` sama sekali, jadi tetap dapat `true`.
      nativeButton={props.render === undefined}
      {...props}
    />
  )
}

export { Button, buttonVariants }
