import Link from "next/link";
import { ChevronLeftIcon, ChevronRightIcon } from "lucide-react";
import { cn } from "@/lib/cn";
import { buttonVariants } from "@/components/ui/button";

/**
 * Pagination Flo City — belum ada di shadcn copy-an sebelumnya. Server
 * component murni: navigasi lewat `href` (query string `page`), bukan
 * `onClick` — supaya halaman admin tetap bisa jadi link yang bisa
 * dibagikan dan tidak menambah client boundary baru untuk hal yang bisa
 * dijawab routing biasa. Tombol pill mengikuti token Button (§5).
 */
export function Pagination({
  currentPage,
  lastPage,
  buildHref,
}: {
  currentPage: number;
  lastPage: number;
  buildHref: (page: number) => string;
}) {
  if (lastPage <= 1) return null;

  const prevDisabled = currentPage <= 1;
  const nextDisabled = currentPage >= lastPage;

  return (
    <nav
      aria-label="Navigasi halaman"
      className="flex items-center justify-between gap-3 pt-2"
    >
      <Link
        href={buildHref(Math.max(1, currentPage - 1))}
        aria-disabled={prevDisabled}
        aria-label="Halaman sebelumnya"
        tabIndex={prevDisabled ? -1 : undefined}
        className={cn(
          buttonVariants({ variant: "outline", size: "sm" }),
          "min-h-11",
          prevDisabled && "pointer-events-none opacity-50"
        )}
      >
        <ChevronLeftIcon />
        Sebelumnya
      </Link>

      <p className="text-fc-body-sm text-fc-muted">
        Halaman <span className="tabular-nums">{currentPage}</span> dari{" "}
        <span className="tabular-nums">{lastPage}</span>
      </p>

      <Link
        href={buildHref(Math.min(lastPage, currentPage + 1))}
        aria-disabled={nextDisabled}
        aria-label="Halaman berikutnya"
        tabIndex={nextDisabled ? -1 : undefined}
        className={cn(
          buttonVariants({ variant: "outline", size: "sm" }),
          "min-h-11",
          nextDisabled && "pointer-events-none opacity-50"
        )}
      >
        Berikutnya
        <ChevronRightIcon />
      </Link>
    </nav>
  );
}
