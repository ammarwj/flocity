"use client";

import * as React from "react";
import { Eye, EyeOff } from "lucide-react";
import { cn } from "@/lib/cn";
import { Input } from "@/components/ui/input";

/**
 * Input kata sandi dengan tombol tampilkan/sembunyikan.
 *
 * Tombolnya `type="button"` supaya tidak ikut men-submit form, 44×44px
 * (target sentuh, CLAUDE.md), dan memakai `aria-pressed` + label yang
 * berubah — pembaca layar mendengar keadaan, bukan hanya ikon.
 *
 * `className` dipasang ke pembungkus (jarak dari label), sisanya ke input.
 */
function PasswordInput({
  className,
  ...props
}: Omit<React.ComponentProps<"input">, "type">) {
  const [visible, setVisible] = React.useState(false);

  return (
    <div className={cn("relative", className)}>
      <Input {...props} type={visible ? "text" : "password"} className="pr-14" />
      <button
        type="button"
        onClick={() => setVisible((v) => !v)}
        aria-pressed={visible}
        aria-label={visible ? "Sembunyikan kata sandi" : "Tampilkan kata sandi"}
        aria-controls={props.id}
        className="absolute top-1/2 right-1 flex size-11 -translate-y-1/2 items-center justify-center rounded-pill text-fc-muted transition-colors hover:text-fc-ink focus-visible:outline-3 focus-visible:outline-offset-[-3px] focus-visible:outline-fc-primary"
      >
        {visible ? <EyeOff className="size-5" aria-hidden="true" /> : <Eye className="size-5" aria-hidden="true" />}
      </button>
    </div>
  );
}

export { PasswordInput };
