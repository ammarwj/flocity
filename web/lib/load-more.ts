import type { ApiCollection } from "@/lib/api/types";

/** Tambahan per klik "Lihat lebih". */
const STEP = 20;
/** Batas `per_page` di API (`QueryParam::perPage()`). */
const API_MAX = 100;
/** Pengaman: `?page=` ditulis siapa saja, dan tiap kelipatan 100 satu panggilan API. */
const MAX_STEPS = 25;

export type LoadedList<T> = {
  data: T[];
  total: number;
  /** Nilai `?page=` berikutnya, atau `null` kalau tidak ada lagi. */
  nextPage: number | null;
};

/**
 * Daftar yang bertambah: `?page=3` berarti 60 yang pertama, bukan hanya
 * 41 sampai 60. Karena keadaannya di URL, membuka profil lalu kembali
 * mendapat daftar sepanjang tadi, dan halamannya tetap di-render server.
 */
export async function loadUpTo<T>(
  page: string | string[] | undefined,
  fetchPage: (query: { page: number; per_page: number }) => Promise<ApiCollection<T>>
): Promise<LoadedList<T>> {
  const parsed = Number(page);
  const steps = Number.isInteger(parsed) ? Math.min(Math.max(parsed, 1), MAX_STEPS) : 1;
  const wanted = steps * STEP;
  const per_page = Math.min(wanted, API_MAX);

  const chunks = await Promise.all(
    Array.from({ length: Math.ceil(wanted / per_page) }, (_, i) => fetchPage({ page: i + 1, per_page }))
  );
  const data = chunks.flatMap((chunk) => chunk.data).slice(0, wanted);
  const total = chunks[0].meta.total;

  return { data, total, nextPage: data.length < total && steps < MAX_STEPS ? steps + 1 : null };
}
