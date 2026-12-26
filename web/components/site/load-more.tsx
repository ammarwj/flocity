import Link from "next/link";
import { LoadMoreLabel } from "@/components/site/load-more-label";
import { buttonVariants } from "@/components/ui/button";

/**
 * Kaki daftar publik: berapa yang tampil, dan tautan untuk menambahnya.
 * Tautan sungguhan, jadi tetap jalan tanpa JavaScript. `replace` supaya
 * tombol kembali meninggalkan direktori, bukan mengurangi daftar 20-20.
 */
export function LoadMore({
  shown,
  total,
  noun,
  href,
}: {
  shown: number;
  total: number;
  noun: string;
  /** `null` = tidak ada lagi yang bisa ditambahkan. */
  href: string | null;
}) {
  if (shown >= total) return null;

  return (
    <div className="mt-8 flex flex-col items-center gap-3 text-center">
      <p className="text-fc-body-sm text-fc-muted">
        Menampilkan <span className="tabular-nums">{shown}</span> dari{" "}
        <span className="tabular-nums">{total}</span> {noun}
        {href === null && ". Persempit dengan pencarian atau filter untuk menemukan yang lain."}
      </p>
      {href !== null && (
        <Link href={href} replace scroll={false} prefetch={false} className={buttonVariants({ variant: "outline" })}>
          <LoadMoreLabel />
        </Link>
      )}
    </div>
  );
}
