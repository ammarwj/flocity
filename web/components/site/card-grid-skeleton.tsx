/**
 * Pengganti kartu direktori dan layanan saat daftarnya masih diambil.
 * Ukurannya mengikuti kartu asli (pita 130px, judul, dua baris, label)
 * supaya halaman tidak melompat saat datanya datang.
 *
 * `band={false}` untuk kartu layanan publik, yang dibuka baris ikon +
 * judul dan tidak punya pita gambar.
 *
 * Denyutnya CSS, bukan Motion: kerangka ini tampil justru sebelum
 * JavaScript siap. `prefers-reduced-motion` sudah mematikannya di
 * `globals.css`.
 */
export function CardGridSkeleton({ count = 8, band = true }: { count?: number; band?: boolean }) {
  return (
    <div role="status">
      <span className="sr-only">Memuat daftar</span>
      <div aria-hidden className="animate-pulse">
        <div className="mb-5 flex h-5.25 items-center">
          <div className="h-3 w-36 rounded-pill bg-fc-line" />
        </div>
        <div className="grid grid-cols-[repeat(auto-fill,minmax(250px,1fr))] gap-4.5">
          {Array.from({ length: count }, (_, i) => (
            <div key={i} className="overflow-hidden rounded-card bg-fc-surface shadow-fc-card">
              {band ? (
                <>
                  <div className="h-[130px] bg-fc-tint-default" />
                  <div className="p-5">
                    <div className="flex h-6.5 items-center">
                      <div className="h-4 w-3/5 rounded-pill bg-fc-line" />
                    </div>
                    <div className="mt-2 flex h-10.5 flex-col justify-evenly">
                      <div className="h-3 w-full rounded-pill bg-fc-bg-hero" />
                      <div className="h-3 w-4/5 rounded-pill bg-fc-bg-hero" />
                    </div>
                    <div className="mt-3 h-6.5 w-24 rounded-pill bg-fc-bg-hero" />
                  </div>
                </>
              ) : (
                <div className="p-5">
                  <div className="flex items-center gap-3">
                    <div className="size-12 shrink-0 rounded-[14px] bg-fc-tint-default" />
                    <div className="h-4 w-3/5 rounded-pill bg-fc-line" />
                  </div>
                  <div className="mt-5 h-3 w-4/5 rounded-pill bg-fc-bg-hero" />
                  <div className="mt-8 h-6 w-3/5 rounded-pill bg-fc-line" />
                  <div className="mt-5 h-11 rounded-pill bg-fc-bg-hero" />
                  <div className="mt-5 h-14 border-t border-fc-line pt-4">
                    <div className="h-3 w-3/4 rounded-pill bg-fc-bg-hero" />
                  </div>
                </div>
              )}
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}
