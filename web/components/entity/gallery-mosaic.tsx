"use client";

import { useCallback, useState } from "react";
import Image from "next/image";
import { Dialog as DialogPrimitive } from "@base-ui/react/dialog";
import { ChevronLeft, ChevronRight, X } from "lucide-react";
import { cn } from "@/lib/cn";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogTitle } from "@/components/ui/dialog";
import type { PublicGalleryItem } from "@/lib/api/types";

/** Tile yang tampil di mozaik; sisanya dibuka lewat penampil. */
const VISIBLE_TILES = 5;

type Photo = PublicGalleryItem & { url: string };

/**
 * Galeri profil publik: mozaik di halaman, penampil layar penuh saat foto
 * diklik. Daun client yang sempit — HTML mozaiknya tetap dirender server
 * (komponen client juga di-SSR), jadi foto dan keterangannya terindeks.
 *
 * Foto pertama dua kali lebar & tinggi tile lain: urutan galeri diatur
 * pemilik di dashboard, jadi foto pertama adalah pilihan sadarnya.
 */
export function GalleryMosaic({ items, entityName }: { items: PublicGalleryItem[]; entityName: string }) {
  const photos = items.filter((item): item is Photo => Boolean(item.url));
  const [open, setOpen] = useState<number | null>(null);

  const step = useCallback(
    (delta: number) => setOpen((current) => (current === null ? current : (current + delta + photos.length) % photos.length)),
    [photos.length],
  );

  if (photos.length === 0) return null;

  const visible = photos.slice(0, VISIBLE_TILES);
  const hidden = photos.length - visible.length;
  const current = open === null ? null : photos[open];

  return (
    <section aria-labelledby="galeri-heading">
      <h2 id="galeri-heading" className="text-[28px] font-bold tracking-[-0.8px] text-fc-ink">
        Galeri
      </h2>
      <ul
        className={cn(
          "mt-5 grid grid-cols-4 auto-rows-37.5 gap-2.5 max-[900px]:grid-cols-2 max-[900px]:auto-rows-30",
          visible.length === 1 && "grid-cols-1 max-[900px]:grid-cols-1",
        )}
      >
        {visible.map((photo, index) => {
          const isLead = index === 0 && visible.length > 1;
          const isLast = index === visible.length - 1 && hidden > 0;
          return (
            <li
              key={photo.id ?? photo.url}
              className={cn(
                isLead && "col-span-2 row-span-2",
                visible.length === 1 && "row-span-2",
              )}
            >
              <button
                type="button"
                onClick={() => setOpen(index)}
                className="relative block size-full overflow-hidden rounded-float bg-fc-tint-default focus-visible:outline-3 focus-visible:outline-offset-3 focus-visible:outline-fc-primary"
                aria-label={isLast ? `Lihat semua ${photos.length} foto` : `Perbesar foto${photo.caption ? `: ${photo.caption}` : ` ${index + 1}`}`}
              >
                <Image
                  src={photo.url}
                  alt={photo.caption ?? `Foto ${entityName}`}
                  fill
                  sizes={isLead ? "(min-width: 900px) 400px, 100vw" : "(min-width: 900px) 200px, 50vw"}
                  className="object-cover"
                />
                {isLast && (
                  <span className="absolute inset-0 grid place-items-center bg-fc-ink/55 text-fc-btn font-semibold text-white">
                    +{hidden} foto
                  </span>
                )}
              </button>
            </li>
          );
        })}
      </ul>

      <Dialog open={open !== null} onOpenChange={(next) => !next && setOpen(null)}>
        <DialogContent
          showCloseButton={false}
          className="max-w-[min(1100px,calc(100%-2rem))] gap-3 bg-fc-ink p-3 sm:max-w-[min(1100px,calc(100%-2rem))]"
          onKeyDown={(event) => {
            if (event.key === "ArrowRight") step(1);
            if (event.key === "ArrowLeft") step(-1);
          }}
        >
          {current && (
            <>
              <div className="relative h-[min(72vh,720px)] w-full">
                <Image
                  src={current.url}
                  alt={current.caption ?? `Foto ${entityName}`}
                  fill
                  sizes="(min-width: 1100px) 1100px, 100vw"
                  className="object-contain"
                />
              </div>
              <div className="flex items-center gap-3 px-2 pb-1">
                <DialogTitle className="flex-1 text-fc-body font-normal leading-normal text-white">
                  {current.caption ?? entityName}
                  <span className="ml-3 text-fc-body-sm text-white/60 tabular-nums">
                    {open! + 1} dari {photos.length}
                  </span>
                </DialogTitle>
                {photos.length > 1 && (
                  <>
                    <Button variant="ghost" size="icon" className="text-white hover:bg-white/10 hover:text-white" onClick={() => step(-1)} aria-label="Foto sebelumnya">
                      <ChevronLeft className="size-5" />
                    </Button>
                    <Button variant="ghost" size="icon" className="text-white hover:bg-white/10 hover:text-white" onClick={() => step(1)} aria-label="Foto berikutnya">
                      <ChevronRight className="size-5" />
                    </Button>
                  </>
                )}
                <DialogPrimitive.Close
                  render={<Button variant="ghost" size="icon" className="text-white hover:bg-white/10 hover:text-white" aria-label="Tutup" />}
                >
                  <X className="size-5" />
                </DialogPrimitive.Close>
              </div>
            </>
          )}
        </DialogContent>
      </Dialog>
    </section>
  );
}
