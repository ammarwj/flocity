import Link from "next/link";
import { CheckIcon, CircleDashedIcon } from "lucide-react";

export type ReadinessItem = {
  label: string;
  done: boolean;
  /** Akibat yang dialami PENGUNJUNG kalau bagian ini kosong. Hanya dibaca saat `done` false. */
  consequence: string;
  href: string;
  action: string;
};

/**
 * Daftar kelengkapan profil.
 *
 * Yang SENGAJA tidak dilakukan: ini BUKAN syarat publikasi. API tidak
 * punya gate kelengkapan sama sekali — `EntityController::publish()`
 * hanya memeriksa izin `entity.publish`, tidak satu pun kolom isi. Kalau
 * daftar ini berbunyi "lengkapi dulu sebelum terbit", web akan
 * mengarang aturan yang server tidak punya, dan itu persis invarian
 * "klien tidak menyusun ulang aturan server". Jadi setiap baris
 * berbicara tentang apa yang DILIHAT pengunjung, bukan tentang apa yang
 * diizinkan sistem.
 *
 * Nol penomoran 01/02/03: ini himpunan syarat agar profil layak dibaca,
 * bukan urutan langkah — mengisi kontak sebelum alamat sama benarnya.
 *
 * Baris yang sudah selesai sengaja diam: teksnya satu baris tanpa
 * tautan, supaya yang belum selesai adalah satu-satunya yang menarik
 * mata. Dua belas baris dengan berat yang sama tidak memberi tahu apa
 * pun tentang apa yang harus dikerjakan hari ini.
 */
export function ProfileReadiness({ items }: { items: ReadinessItem[] }) {
  const remaining = items.filter((item) => !item.done).length;

  return (
    <section className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-6">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 className="text-fc-h3-card font-semibold text-fc-ink">Kelengkapan profil</h2>
        <p className="text-fc-body-sm text-fc-muted">
          {remaining === 0
            ? "Semua bagian sudah terisi."
            : `${remaining} dari ${items.length} bagian belum terisi.`}
        </p>
      </div>

      <ul className="mt-5 flex flex-col">
        {items.map((item) => (
          <li
            key={item.label}
            className="flex gap-3 border-t border-fc-line py-4 first:border-t-0 first:pt-0"
          >
            {item.done ? (
              // Dua ikon, satu set (lucide), satu ukuran 18px, stroke
              // bawaan. Keduanya mengambil warna peran teksnya: hijau
              // `ok` menandakan selesai, `muted` menandakan belum —
              // warna yang berarti sesuatu, bukan warna per baris.
              <CheckIcon
                aria-hidden="true"
                className="mt-0.5 size-[18px] shrink-0 text-fc-ok-ink"
              />
            ) : (
              <CircleDashedIcon
                aria-hidden="true"
                className="mt-0.5 size-[18px] shrink-0 text-fc-muted"
              />
            )}

            <div className="min-w-0 flex-1">
              <p
                className={
                  item.done
                    ? "text-fc-body text-fc-muted"
                    : "text-fc-body font-semibold text-fc-ink"
                }
              >
                {item.label}
              </p>

              {/*
                Teks akibat + tautan HANYA pada baris yang belum selesai.
                Baris selesai yang tetap membawa tautan "Ubah" membuat
                seluruh daftar terlihat sama sibuknya, dan daftar yang
                semuanya sama sibuk tidak menunjukkan apa pun.
              */}
              {!item.done && (
                <>
                  <p className="mt-1 text-fc-body-sm text-fc-muted">{item.consequence}</p>
                  <Link
                    href={item.href}
                    className="mt-2 inline-flex min-h-11 items-center text-fc-body-sm font-semibold text-fc-primary hover:underline"
                  >
                    {item.action}
                  </Link>
                </>
              )}
            </div>
          </li>
        ))}
      </ul>
    </section>
  );
}
