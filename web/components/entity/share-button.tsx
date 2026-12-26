"use client";

import { useSyncExternalStore } from "react";
import { Link2, Share2 } from "lucide-react";
import { toast } from "sonner";
import { BrandIcon } from "@/components/site/brand-icon";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { facebookShareHref, whatsappShareHref } from "@/lib/share";

const noSubscribe = () => () => {};

/** Lembar bagikan bawaan hanya di layar sentuh; di komputer isinya jarang berguna. */
function hasShareSheet(): boolean {
  return typeof navigator.share === "function" && window.matchMedia("(pointer: coarse)").matches;
}

const itemClass = "min-h-11 cursor-pointer gap-3 px-3 text-fc-body text-fc-ink";

export function ShareButton({ title, url, className }: { title: string; url: string; className?: string }) {
  const native = useSyncExternalStore(noSubscribe, hasShareSheet, () => false);

  async function copy() {
    try {
      await navigator.clipboard.writeText(url);
      toast.success("Tautan disalin.");
    } catch {
      toast.error("Tautan tidak bisa disalin. Salin dari bilah alamat.");
    }
  }

  async function openShareSheet() {
    try {
      await navigator.share({ title, url });
    } catch (error) {
      // Menutup lembar bagikan bukan kegagalan.
      if (error instanceof DOMException && error.name === "AbortError") return;
      await copy();
    }
  }

  const label = (
    <>
      <Share2 aria-hidden />
      Bagikan
    </>
  );

  if (native) {
    return (
      <Button type="button" variant="outline" className={className} onClick={openShareSheet}>
        {label}
      </Button>
    );
  }

  return (
    <DropdownMenu>
      <DropdownMenuTrigger render={<Button type="button" variant="outline" className={className} />}>
        {label}
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" sideOffset={8} className="w-52">
        <DropdownMenuItem className={itemClass} onClick={copy}>
          <Link2 aria-hidden />
          Salin tautan
        </DropdownMenuItem>
        <DropdownMenuItem
          className={itemClass}
          render={<a href={whatsappShareHref(title, url)} target="_blank" rel="noopener noreferrer" />}
        >
          <BrandIcon type="whatsapp" />
          WhatsApp
        </DropdownMenuItem>
        <DropdownMenuItem
          className={itemClass}
          render={<a href={facebookShareHref(url)} target="_blank" rel="noopener noreferrer" />}
        >
          <BrandIcon type="facebook" />
          Facebook
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
